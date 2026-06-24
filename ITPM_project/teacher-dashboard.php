<?php
session_start();

// ── NO-CACHE HEADERS ──
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');

// ── SESSION CHECK ──
if (!isset($_SESSION['teacher_logged_in']) || !$_SESSION['teacher_logged_in']) {
    header('Location: teacher-login.php');
    exit;
}

// ── DATABASE CONNECTION ──
// TODO: Update these credentials to match your setup
$host   = 'localhost';
$dbname = 'kinder_db';   // <-- palitan ng tamang DB name mo
$dbuser = 'root';          // <-- palitan ng tamang username mo
$dbpass = '';              // <-- palitan ng tamang password mo

$pdo = null;
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    // Connection failed — dashboard will still load, profile modal will show error
}

// ── HANDLE AJAX: GET PROFILE ──
if (isset($_GET['action']) && $_GET['action'] === 'get_profile') {
    header('Content-Type: application/json');
    if (!$pdo) { echo json_encode(['success'=>false,'message'=>'Database connection failed.']); exit; }
    $stmt = $pdo->prepare("SELECT teacher_uname, teacher_email, teacher_fname, teacher_mname, teacher_lname, teacher_number, teacher_age, teacher_sex FROM Teacher WHERE teacher_id = ?");
    $stmt->execute([$_SESSION['teacher_id']]);
    $row = $stmt->fetch();
    if ($row) {
        echo json_encode(['success'=>true,'data'=>$row]);
    } else {
        echo json_encode(['success'=>false,'message'=>'Teacher not found.']);
    }
    exit;
}

// ── HANDLE AJAX: UPDATE PROFILE ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    header('Content-Type: application/json');
    if (!$pdo) { echo json_encode(['success'=>false,'message'=>'Database connection failed.']); exit; }

    $fname   = trim($_POST['teacher_fname']   ?? '');
    $mname   = trim($_POST['teacher_mname']   ?? '');
    $lname   = trim($_POST['teacher_lname']   ?? '');
    $age     = intval($_POST['teacher_age']   ?? 0);
    $sex     = trim($_POST['teacher_sex']     ?? '');
    $number  = trim($_POST['teacher_number']  ?? '');
    $email   = trim($_POST['teacher_email']   ?? '');
    $uname   = trim($_POST['teacher_uname']   ?? '');

    // Basic validation
    if (!$fname || !$lname || !$email || !$uname) {
        echo json_encode(['success'=>false,'message'=>'First name, last name, email, and username are required.']); exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success'=>false,'message'=>'Invalid email address.']); exit;
    }

    // Check duplicate username/email (excluding current teacher)
    $chk = $pdo->prepare("SELECT teacher_id FROM Teacher WHERE (teacher_uname = ? OR teacher_email = ?) AND teacher_id != ?");
    $chk->execute([$uname, $email, $_SESSION['teacher_id']]);
    if ($chk->fetch()) {
        echo json_encode(['success'=>false,'message'=>'Username or email is already taken by another account.']); exit;
    }

    $stmt = $pdo->prepare("UPDATE Teacher SET teacher_fname=?, teacher_mname=?, teacher_lname=?, teacher_age=?, teacher_sex=?, teacher_number=?, teacher_email=?, teacher_uname=? WHERE teacher_id=?");
    $stmt->execute([$fname, $mname, $lname, $age, $sex, $number, $email, $uname, $_SESSION['teacher_id']]);

    // Update session name
    $_SESSION['teacher_name'] = $fname . ' ' . $lname;

    echo json_encode(['success'=>true,'message'=>'Profile updated successfully!', 'new_name'=> $fname . ' ' . $lname]);
    exit;
}

// ── FETCH STATS FROM DB ──
$stat_students = 0;
$stat_lessons  = 0;
$stat_quizzes  = 0;
$stat_finals   = 0;

$weekly_progress_data = [0,0,0,0,0,0];
$completion_done = 0;
$completion_inp  = 0;
$completion_ns   = 0;
$lesson_names    = [];
$lesson_completion = [];
$lesson_avg_all  = [];
$lesson_avg_sec1 = [];
$lesson_avg_sec2 = [];
$top_students    = [];
$recentActivity  = [];
$studentSummary  = [];

if ($pdo) {
    $stat_students = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $stat_lessons  = (int)$pdo->query("SELECT COUNT(*) FROM lessons")->fetchColumn();
    $stat_quizzes  = (int)$pdo->query("SELECT COUNT(*) FROM quizzes")->fetchColumn();
    $stat_finals   = $stat_lessons;
    $total_lessons = $stat_lessons;
    $total_quizzes = $stat_quizzes;

    // ── Lesson names ──
    $lrows = $pdo->query("SELECT lesson_id, lesson_name FROM lessons ORDER BY lesson_id")->fetchAll();
    foreach ($lrows as $lr) {
        $lesson_names[$lr['lesson_id']] = ucfirst($lr['lesson_name']);
    }

    // ── All students with section ──
    $all_students = $pdo->query("SELECT student_id, section_id FROM students")->fetchAll();

    // Completed quizzes per student (score > 0)
    $student_quiz_done = [];
    foreach ($pdo->query("SELECT student_id, COUNT(*) as cnt FROM student_activity_progress WHERE status='completed' AND score>0 GROUP BY student_id")->fetchAll() as $r)
        $student_quiz_done[$r['student_id']] = (int)$r['cnt'];

    // Completed final exams per student (distinct lessons)
    $student_exam_done = [];
    foreach ($pdo->query("SELECT student_id, COUNT(DISTINCT lesson_id) as cnt FROM final_exam_result GROUP BY student_id")->fetchAll() as $r)
        $student_exam_done[$r['student_id']] = (int)$r['cnt'];

    // Students with any activity
    $students_with_any = array_unique(array_merge(
        array_column($pdo->query("SELECT DISTINCT student_id FROM student_activity_progress")->fetchAll(), 'student_id'),
        array_column($pdo->query("SELECT DISTINCT student_id FROM final_exam_result")->fetchAll(), 'student_id')
    ));

    $all_students_indexed = [];
    foreach ($all_students as $s) {
        $sid   = $s['student_id'];
        $qdone = $student_quiz_done[$sid] ?? 0;
        $edone = $student_exam_done[$sid] ?? 0;
        if ($qdone >= $total_quizzes && $edone >= $total_lessons) $s['status'] = 'done';
        elseif (in_array($sid, $students_with_any))               $s['status'] = 'in_progress';
        else                                                       $s['status'] = 'not_started';
        $all_students_indexed[$sid] = $s;
    }

    $completion_done = count(array_filter($all_students_indexed, fn($s) => $s['status'] === 'done'));
    $completion_inp  = count(array_filter($all_students_indexed, fn($s) => $s['status'] === 'in_progress'));
    $completion_ns   = count(array_filter($all_students_indexed, fn($s) => $s['status'] === 'not_started'));

    // ── Weekly progress ──
    $weekly_raw = $pdo->query("
        SELECT student_id, MIN(dt) as first_dt FROM (
            SELECT student_id, MIN(updated_at) as dt FROM student_activity_progress GROUP BY student_id
            UNION ALL
            SELECT student_id, MIN(date_time_completed) as dt FROM final_exam_result GROUP BY student_id
        ) t GROUP BY student_id
    ")->fetchAll();
    if ($weekly_raw) {
        $dates = array_column($weekly_raw, 'first_dt');
        sort($dates);
        $earliest = strtotime($dates[0]);
        for ($w = 1; $w <= 6; $w++) {
            $week_end = $earliest + ($w * 7 * 86400);
            $cnt = 0;
            foreach ($weekly_raw as $wr) { if (strtotime($wr['first_dt']) <= $week_end) $cnt++; }
            $weekly_progress_data[$w - 1] = $cnt;
        }
    }

    // ── Per-lesson completion bars ──
    foreach ($lrows as $lr) {
        $lid = $lr['lesson_id'];
        $quizzes_in_lesson = (int)$pdo->query("SELECT COUNT(*) FROM quizzes WHERE lesson_id = $lid")->fetchColumn();
        $stmt = $pdo->prepare("
            SELECT s.student_id,
                COALESCE((SELECT COUNT(*) FROM student_activity_progress sap
                    JOIN quizzes q ON sap.quizzes_id=q.quizzes_id
                    WHERE sap.student_id=s.student_id AND q.lesson_id=? AND sap.status='completed' AND sap.score>0),0) AS quiz_done,
                COALESCE((SELECT COUNT(*) FROM final_exam_result fe WHERE fe.student_id=s.student_id AND fe.lesson_id=?),0) AS exam_done
            FROM students s");
        $stmt->execute([$lid, $lid]);
        $d = $i = $n = 0;
        foreach ($stmt->fetchAll() as $r2) {
            $qd = (int)$r2['quiz_done']; $ed = (int)$r2['exam_done'];
            if ($qd >= $quizzes_in_lesson && $ed >= 1) $d++;
            elseif ($qd > 0 || $ed > 0)               $i++;
            else                                        $n++;
        }
        $lesson_completion[$lid] = ['done'=>$d,'in_progress'=>$i,'not_started'=>$n,'total'=>$stat_students];
    }

    // ── Average score per lesson (all / sec1 / sec2) ──
    foreach ($lrows as $lr) {
        $lid = $lr['lesson_id'];
        foreach (['all', 1, 2] as $sec) {
            $sf = ($sec === 'all') ? '' : "AND s.section_id=$sec";
            $stmt = $pdo->prepare("
                SELECT AVG(combined_score) FROM (
                    SELECT sap.score AS combined_score FROM student_activity_progress sap
                    JOIN quizzes q ON sap.quizzes_id=q.quizzes_id JOIN students s ON sap.student_id=s.student_id
                    WHERE q.lesson_id=? AND sap.status='completed' AND sap.score>0 $sf
                    UNION ALL
                    SELECT fe.score FROM final_exam_result fe
                    JOIN students s ON fe.student_id=s.student_id WHERE fe.lesson_id=? $sf
                ) scores");
            $stmt->execute([$lid, $lid]);
            $avg = $stmt->fetchColumn();
            $avg = $avg !== null ? round((float)$avg, 1) : 0;
            if ($sec === 'all') $lesson_avg_all[$lid]  = $avg;
            elseif ($sec == 1)  $lesson_avg_sec1[$lid] = $avg;
            else                $lesson_avg_sec2[$lid] = $avg;
        }
    }

    // ── Top 5 students ──
    $top_stmt = $pdo->query("
        SELECT s.student_id, CONCAT(s.student_fname,' ',s.student_lname) AS full_name, s.section_id,
            ROUND(
                (COALESCE((SELECT SUM(sap.score) FROM student_activity_progress sap WHERE sap.student_id=s.student_id AND sap.score>0),0)
                +COALESCE((SELECT SUM(fe.score) FROM final_exam_result fe WHERE fe.student_id=s.student_id),0))
                /NULLIF(
                    COALESCE((SELECT COUNT(*) FROM student_activity_progress sap WHERE sap.student_id=s.student_id AND sap.score>0),0)
                    +COALESCE((SELECT COUNT(*) FROM final_exam_result fe WHERE fe.student_id=s.student_id),0)
                ,0)
            ,1) AS avg_pct
        FROM students s HAVING avg_pct IS NOT NULL ORDER BY avg_pct DESC LIMIT 5");
    $top_students = $top_stmt->fetchAll();

    // ── Recent Activity (last 10) with quiz_id, full date ──
    $ra = $pdo->query("
        SELECT CONCAT(s.student_fname,' ',s.student_lname) AS name,
            sap.quizzes_id AS quiz_id,
            q.quizzes_name AS quiz_name,
            l.lesson_name AS lesson,
            sap.score AS score,
            sap.updated_at AS dt
        FROM student_activity_progress sap
        JOIN students s ON sap.student_id=s.student_id
        JOIN quizzes q ON sap.quizzes_id=q.quizzes_id
        JOIN lessons l ON q.lesson_id=l.lesson_id
        WHERE sap.status='completed' AND sap.score>0
        ORDER BY sap.updated_at DESC LIMIT 10")->fetchAll();
    foreach ($ra as $r) {
        $recentActivity[] = [
            'name'      => $r['name'],
            'quiz_id'   => $r['quiz_id'],
            'quiz_name' => ucwords(str_replace('_',' ',$r['quiz_name'])),
            'lesson'    => ucfirst($r['lesson']),
            'score'     => (int)$r['score'],
            'date'      => date('M j, Y g:i A', strtotime($r['dt'])),
        ];
    }

    // ── Student Summary with best lesson + needs_help ──
    $ss = $pdo->query("
        SELECT s.student_id, s.section_id, CONCAT(s.student_fname,' ',s.student_lname) AS name,
            (SELECT COUNT(DISTINCT lesson_id) FROM final_exam_result WHERE student_id=s.student_id) AS lessons_done,
            ROUND(
                (COALESCE((SELECT SUM(sap.score) FROM student_activity_progress sap WHERE sap.student_id=s.student_id AND sap.score>0),0)
                +COALESCE((SELECT SUM(fe.score) FROM final_exam_result fe WHERE fe.student_id=s.student_id),0))
                /NULLIF(
                    COALESCE((SELECT COUNT(*) FROM student_activity_progress sap WHERE sap.student_id=s.student_id AND sap.score>0),0)
                    +COALESCE((SELECT COUNT(*) FROM final_exam_result fe WHERE fe.student_id=s.student_id),0)
                ,0)
            ,1) AS overall_pct
        FROM students s ORDER BY overall_pct DESC LIMIT 20")->fetchAll();

    foreach ($ss as $r) {
        $sid        = $r['student_id'];
        $overall    = (float)($r['overall_pct'] ?? 0);
        $lessons_done = (int)$r['lessons_done'];
        $section_id = (int)$r['section_id'];

        // Best lesson: lesson with highest avg score for this student (quizzes + final exam)
        $best_lesson = '—';
        $best_stmt = $pdo->prepare("
            SELECT l.lesson_name, AVG(sc) as avg_sc FROM (
                SELECT q.lesson_id, sap.score AS sc FROM student_activity_progress sap
                JOIN quizzes q ON sap.quizzes_id=q.quizzes_id
                WHERE sap.student_id=? AND sap.status='completed' AND sap.score>0
                UNION ALL
                SELECT fe.lesson_id, fe.score AS sc FROM final_exam_result fe WHERE fe.student_id=?
            ) scores JOIN lessons l ON l.lesson_id=scores.lesson_id
            GROUP BY scores.lesson_id, l.lesson_name ORDER BY avg_sc DESC LIMIT 1");
        $best_stmt->execute([$sid, $sid]);
        $bl = $best_stmt->fetch();
        if ($bl) $best_lesson = ucfirst($bl['lesson_name']);

        // Needs help: overall avg < 70 (threshold for struggling students)
        $needs_help = $overall > 0 && $overall < 70;

        $studentSummary[] = [
            'name'        => $r['name'],
            'progress'    => $overall,
            'lessonsDone' => $lessons_done,
            'bestLesson'  => $best_lesson,
            'needsHelp'   => $needs_help,
            'sectionId'   => $section_id,
        ];
    }
}

$teacher_name = $_SESSION['teacher_name'] ?? 'Teacher';
$hour = (int)date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard — E-KINDER</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        :root { --green-dark:#0d5407; --green-mid:#1a7a0d; --sidebar-w:260px; --nav-h:64px; --cream:#f7f9f4; }
        * { box-sizing:border-box; margin:0; padding:0; }
        body { font-family:'Nunito',sans-serif; background:var(--cream); min-height:100vh; display:flex; overflow-x:hidden; max-width:100vw; }

        /* ── SIDEBAR ── */
        .sidebar { width:var(--sidebar-w); background:var(--green-dark); min-height:100vh; position:fixed; top:0; left:0; display:flex; flex-direction:column; z-index:200; transition:transform 0.3s ease; }
        .sidebar-brand { padding:28px 24px 20px; display:flex; align-items:center; gap:12px; border-bottom:1px solid rgba(255,255,255,0.08); }
        .sidebar-brand-icon { width:44px; height:44px; background:rgba(255,255,255,0.12); border-radius:14px; display:flex; align-items:center; justify-content:center; font-size:1.1rem; color:#fff; border:1.5px solid rgba(255,255,255,0.15); flex-shrink:0; }
        .sidebar-brand-text { font-family:'Fredoka One',cursive; font-size:1.4rem; color:#fff; letter-spacing:1px; }
        .sidebar-brand-sub { font-size:0.68rem; color:rgba(255,255,255,0.5); font-weight:700; letter-spacing:0.5px; }
        .sidebar-section-label { font-size:0.65rem; font-weight:800; letter-spacing:1.5px; color:rgba(255,255,255,0.35); text-transform:uppercase; padding:20px 24px 8px; }
        .sidebar-nav { flex:1; padding:8px 12px; }
        .nav-item { display:flex; align-items:center; gap:12px; padding:11px 14px; border-radius:12px; color:rgba(255,255,255,0.65); font-family:'Fredoka One',cursive; font-size:0.95rem; transition:background 0.2s,color 0.2s,transform 0.15s; text-decoration:none; margin-bottom:2px; }
        .nav-item:hover { background:rgba(255,255,255,0.08); color:#fff; transform:translateX(3px); }
        .nav-item.active { background:rgba(255,255,255,0.15); color:#fff; }
        .nav-item .nav-icon { width:34px; height:34px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:0.9rem; background:rgba(255,255,255,0.08); flex-shrink:0; transition:background 0.2s; }
        .nav-item.active .nav-icon, .nav-item:hover .nav-icon { background:rgba(255,255,255,0.18); }
        .sidebar-footer { padding:16px 12px; border-top:1px solid rgba(255,255,255,0.08); }

        /* ── TEACHER PROFILE BUTTON (clickable) ── */
        .teacher-profile {
            display:flex; align-items:center; gap:10px; padding:10px 12px;
            border-radius:12px; background:rgba(255,255,255,0.07);
            margin-bottom:8px; cursor:pointer;
            transition:background 0.2s, transform 0.15s;
            border:1.5px solid transparent;
            position:relative;
        }
        .teacher-profile:hover {
            background:rgba(255,255,255,0.14);
            border-color:rgba(255,255,255,0.15);
            transform:translateX(2px);
        }
        .teacher-profile:hover .teacher-edit-hint { opacity:1; }
        .teacher-edit-hint {
            position:absolute; right:10px; top:50%; transform:translateY(-50%);
            font-size:0.7rem; color:rgba(255,255,255,0.4);
            opacity:0; transition:opacity 0.2s;
        }
        .teacher-avatar { width:36px; height:36px; border-radius:50%; background:rgba(255,255,255,0.2); display:flex; align-items:center; justify-content:center; font-size:0.9rem; color:#fff; flex-shrink:0; }
        .teacher-info-wrap { min-width:0; flex:1; overflow:hidden; }
        .teacher-name-text { font-family:'Fredoka One',cursive; font-size:0.88rem; color:#fff; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:140px; display:block; }
        .teacher-role { font-size:0.68rem; color:rgba(255,255,255,0.45); font-weight:700; }
        .btn-logout { display:flex; align-items:center; justify-content:center; gap:7px; width:100%; padding:9px; background:rgba(255,100,100,0.15); border:1.5px solid rgba(255,100,100,0.25); border-radius:10px; color:#ff8a8a; font-family:'Fredoka One',cursive; font-size:0.85rem; cursor:pointer; text-decoration:none; transition:background 0.2s,color 0.2s; }
        .btn-logout:hover { background:rgba(255,100,100,0.25); color:#ffb3b3; }

        /* ── MAIN ── */
        .main-wrap { margin-left:var(--sidebar-w); flex:1; display:flex; flex-direction:column; min-height:100vh; min-width:0; overflow-x:hidden; width:calc(100% - var(--sidebar-w)); }
        .sidebar-backdrop { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.45); z-index:199; }
        .topbar { height:var(--nav-h); background:#fff; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; padding:0 32px; gap:16px; position:sticky; top:0; z-index:100; box-shadow:0 2px 12px rgba(0,0,0,0.04); }
        .topbar-title { font-family:'Fredoka One',cursive; font-size:1.15rem; color:var(--green-dark); flex:1; }
        .topbar-date { font-size:0.8rem; color:#aaa; font-weight:700; white-space:nowrap; }
        .main-content { padding:32px; flex:1; overflow-x:hidden; }
        /* scroll hint on tables */
        .table-scroll-hint { display:none; font-size:0.7rem; color:#bbb; font-weight:700; text-align:right; padding:4px 16px 0; letter-spacing:0.3px; }
        .table-scroll-hint i { margin-right:3px; }

        /* ── GREETING ── */
        .greeting-banner { background:linear-gradient(135deg,var(--green-dark) 0%,#1f8c10 60%,#2da619 100%); border-radius:24px; padding:32px 36px; display:flex; align-items:center; justify-content:space-between; margin-bottom:28px; position:relative; overflow:hidden; box-shadow:0 8px 28px rgba(13,84,7,0.25); }
        .greeting-banner::before { content:''; position:absolute; top:-60px; right:-60px; width:240px; height:240px; border-radius:50%; background:rgba(255,255,255,0.06); }
        .greeting-banner::after { content:''; position:absolute; bottom:-40px; right:120px; width:160px; height:160px; border-radius:50%; background:rgba(255,255,255,0.04); }
        .greeting-text { position:relative; z-index:1; }
        .greeting-hello { font-size:0.9rem; color:rgba(255,255,255,0.7); font-weight:700; margin-bottom:4px; }
        .greeting-name { font-family:'Fredoka One',cursive; font-size:2rem; color:#fff; margin-bottom:6px; }
        .greeting-desc { font-size:0.88rem; color:rgba(255,255,255,0.65); font-weight:600; }
        .greeting-icon { position:relative; z-index:1; width:72px; height:72px; background:rgba(255,255,255,0.12); border-radius:20px; display:flex; align-items:center; justify-content:center; font-size:2rem; color:#fff; border:1.5px solid rgba(255,255,255,0.2); }

        /* ── STATS ── */
        .stats-row { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:28px; }
        @media(max-width:1300px){ .stats-row { grid-template-columns:repeat(2,1fr); } }
        .stat-card { background:#fff; border-radius:18px; padding:20px 22px; display:flex; align-items:center; gap:16px; box-shadow:0 2px 12px rgba(0,0,0,0.05); border:1.5px solid #f0f0f0; transition:transform 0.2s,box-shadow 0.2s; min-width:0; overflow:hidden; }
        .stat-card:hover { transform:translateY(-3px); box-shadow:0 8px 24px rgba(0,0,0,0.09); }
        .stat-icon { width:50px; height:50px; border-radius:14px; display:flex; align-items:center; justify-content:center; font-size:1.2rem; color:#fff; flex-shrink:0; }
        .stat-num { font-family:'Fredoka One',cursive; font-size:1.8rem; color:#1a1a2e; line-height:1; margin-bottom:3px; }
        .stat-label { font-size:0.75rem; color:#aaa; font-weight:700; }

        /* ── SECTION HEAD ── */
        .section-head { display:flex; align-items:center; gap:14px; margin-bottom:20px; }
        .section-head-line { flex:1; height:1.5px; background:#e8e8e8; }
        .section-head-text { font-family:'Fredoka One',cursive; font-size:0.85rem; color:#ccc; letter-spacing:2.5px; white-space:nowrap; text-transform:uppercase; }

        /* ── CHARTS ── */
        .charts-row { display:grid; grid-template-columns:2fr 1fr; gap:20px; margin-bottom:28px; }
        @media(max-width:1200px){ .charts-row { grid-template-columns:1fr; } }
        .chart-card { background:#fff; border-radius:20px; padding:24px; box-shadow:0 3px 14px rgba(0,0,0,0.05); border:1.5px solid #f0f0f0; overflow:hidden; min-width:0; }
        .chart-card-title { font-family:'Fredoka One',cursive; font-size:1rem; color:#1a1a2e; margin-bottom:4px; }
        .chart-card-sub { font-size:0.72rem; color:#bbb; font-weight:700; margin-bottom:20px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:100%; }
        .chart-wrap { position:relative; height:240px; width:100%; overflow:hidden; }
        .charts-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:28px; }
        @media(max-width:1200px){ .charts-row-2 { grid-template-columns:1fr; } }

        /* ── TABLES ── */
        .table-card { background:#fff; border-radius:20px; box-shadow:0 3px 14px rgba(0,0,0,0.05); border:1.5px solid #f0f0f0; overflow:hidden; margin-bottom:28px; }
        .table-card-inner { overflow-x:auto; -webkit-overflow-scrolling:touch; }
        .table-card-head { padding:18px 24px 14px; display:flex; align-items:center; justify-content:space-between; border-bottom:1px solid #f5f5f5; }
        .table-card-title { font-family:'Fredoka One',cursive; font-size:1rem; color:#1a1a2e; }
        .table-card-sub { font-size:0.72rem; color:#bbb; font-weight:700; }
        .table-card table { width:100%; border-collapse:collapse; }
        .table-card thead tr { background:#f8faf8; border-bottom:2px solid #f0f0f0; }
        .table-card thead th { padding:12px 20px; font-family:'Fredoka One',cursive; font-size:0.78rem; color:#888; text-transform:uppercase; letter-spacing:1px; font-weight:400; white-space:nowrap; }
        .table-card tbody tr { border-bottom:1px solid #f5f5f5; transition:background 0.15s; }
        .table-card tbody tr:last-child { border-bottom:none; }
        .table-card tbody tr:hover { background:#f9fdf9; }
        .table-card tbody td { padding:12px 20px; font-size:0.85rem; font-weight:600; color:#2d2d2d; vertical-align:middle; white-space:nowrap; }
        .empty-state { text-align:center; padding:48px 24px; color:#ddd; }
        .empty-state i { font-size:2.2rem; margin-bottom:10px; display:block; }
        .empty-state p { font-family:'Fredoka One',cursive; font-size:0.95rem; }
        .student-info { display:flex; align-items:center; gap:10px; }
        .student-av { width:32px; height:32px; border-radius:50%; background:#e8f5e2; display:flex; align-items:center; justify-content:center; font-family:'Fredoka One',cursive; font-size:0.78rem; color:#0d5407; flex-shrink:0; }
        .progress-sm { display:flex; align-items:center; gap:8px; }
        .progress-sm-bar { flex:1; height:6px; background:#f0f0f0; border-radius:99px; overflow:hidden; min-width:70px; }
        .progress-sm-fill { height:100%; border-radius:99px; background:var(--green-dark); }
        .progress-sm-pct { font-family:'Fredoka One',cursive; font-size:0.78rem; color:var(--green-dark); white-space:nowrap; }
        .badge-lesson { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:50px; font-size:0.68rem; font-weight:800; background:#f0f0f0; color:#888; }

        /* ── MOBILE ── */
        .mobile-toggle { display:none; position:fixed; top:12px; right:16px; width:44px; height:44px; background:var(--green-dark); color:#fff; border:none; border-radius:50%; font-size:1rem; cursor:pointer; z-index:400; box-shadow:0 4px 16px rgba(13,84,7,0.35); align-items:center; justify-content:center; }
        @media(max-width:768px){
            .sidebar{transform:translateX(-100%);} 
            .sidebar.open{transform:translateX(0);} 
            .main-wrap{margin-left:0;width:100%;} 
            .mobile-toggle{display:flex;}
            .topbar { padding:0 16px; padding-right:68px; }
            .main-content { padding:16px; }
            .greeting-banner { padding:20px 20px; margin-bottom:16px; }
            .greeting-name { font-size:1.5rem; }
            .stats-row { grid-template-columns:repeat(2,1fr); gap:10px; margin-bottom:16px; }
            .stat-card { padding:14px 14px; gap:10px; }
            .stat-num { font-size:1.5rem; }
            .charts-row { grid-template-columns:1fr; gap:14px; margin-bottom:16px; }
            .charts-row-2 { grid-template-columns:1fr; gap:14px; margin-bottom:16px; }
            .chart-card { padding:16px; min-width:0; overflow:hidden; }
            .chart-wrap { height:190px !important; width:100% !important; overflow:hidden; }
            .chart-wrap canvas { max-width:100% !important; }
            .chart-card-sub { white-space:normal; font-size:0.68rem; margin-bottom:12px; }
            .table-card { overflow-x:auto; margin-bottom:16px; }
            .table-card-inner { overflow-x:auto; -webkit-overflow-scrolling:touch; }
            .table-card table { min-width:520px; }
            #summaryTable { min-width:680px; }
            .table-card thead th { padding:10px 12px; font-size:0.72rem; }
            .table-card tbody td { padding:10px 12px; font-size:0.8rem; }
            .table-card-head { padding:14px 16px 10px; }
            .section-head { margin-bottom:12px; }
            .progress-sm-bar { min-width:50px; }
            .table-scroll-hint { display:block; }
        }
        @media(max-width:400px){
            .stats-row { grid-template-columns:1fr 1fr; gap:8px; }
            .stat-card { padding:12px 10px; gap:8px; border-radius:14px; }
            .stat-num { font-size:1.3rem; }
            .stat-label { font-size:0.68rem; }
            .stat-icon { width:40px; height:40px; font-size:1rem; }
        }
        @media(min-width:769px) and (max-width:1024px){
            .stats-row { grid-template-columns:repeat(2,1fr); }
            .charts-row { grid-template-columns:1fr; }
            .charts-row-2 { grid-template-columns:1fr; }
            .main-content { padding:20px 24px; }
            .table-card { overflow-x:auto; }
            .table-card-inner { overflow-x:auto; -webkit-overflow-scrolling:touch; }
            .table-card table { min-width:520px; }
            #summaryTable { min-width:680px; }
            .table-scroll-hint { display:block; }
        }

        /* ══════════════════════════════════════
           PROFILE MODAL OVERLAY
        ══════════════════════════════════════ */
        .profile-overlay {
            position:fixed; inset:0; z-index:1000;
            background:rgba(0,0,0,0.55);
            backdrop-filter:blur(4px);
            display:flex; align-items:center; justify-content:center;
            opacity:0; visibility:hidden;
            transition:opacity 0.25s, visibility 0.25s;
        }
        .profile-overlay.active { opacity:1; visibility:visible; }

        .profile-modal {
            background:#fff; border-radius:24px;
            width:min(580px, 95vw);
            max-height:90vh; overflow-y:auto;
            box-shadow:0 24px 60px rgba(0,0,0,0.22);
            transform:translateY(20px) scale(0.97);
            transition:transform 0.25s;
            position:relative;
        }
        .profile-overlay.active .profile-modal { transform:translateY(0) scale(1); }

        /* Modal Header */
        .profile-modal-header {
            background:linear-gradient(135deg,#0d5407,#1f8c10);
            border-radius:24px 24px 0 0;
            padding:28px 28px 24px;
            display:flex; align-items:center; gap:16px;
            position:relative;
        }
        .profile-modal-avatar {
            width:64px; height:64px; border-radius:50%;
            background:rgba(255,255,255,0.18);
            border:3px solid rgba(255,255,255,0.3);
            display:flex; align-items:center; justify-content:center;
            font-size:1.5rem; color:#fff; flex-shrink:0;
        }
        .profile-modal-title { font-family:'Fredoka One',cursive; font-size:1.3rem; color:#fff; margin-bottom:2px; }
        .profile-modal-sub { font-size:0.75rem; color:rgba(255,255,255,0.6); font-weight:700; }
        .profile-modal-close {
            position:absolute; top:16px; right:18px;
            width:34px; height:34px; border-radius:50%;
            background:rgba(255,255,255,0.12); border:1.5px solid rgba(255,255,255,0.2);
            color:#fff; font-size:0.85rem; cursor:pointer;
            display:flex; align-items:center; justify-content:center;
            transition:background 0.2s;
        }
        .profile-modal-close:hover { background:rgba(255,255,255,0.22); }

        /* Modal Body */
        .profile-modal-body { padding:26px 28px 28px; }

        .form-section-label {
            font-size:0.65rem; font-weight:800; letter-spacing:1.5px;
            color:#0d5407; text-transform:uppercase;
            margin-bottom:12px; margin-top:20px;
            display:flex; align-items:center; gap:8px;
        }
        .form-section-label:first-child { margin-top:0; }
        .form-section-label::after { content:''; flex:1; height:1px; background:#e8f5e2; }

        .form-row { display:grid; gap:12px; margin-bottom:0; }
        .form-row.cols-3 { grid-template-columns:1fr 1fr 1fr; }
        .form-row.cols-2 { grid-template-columns:1fr 1fr; }
        .form-row.cols-1 { grid-template-columns:1fr; }
        @media(max-width:500px){
            .form-row.cols-3 { grid-template-columns:1fr; }
            .form-row.cols-2 { grid-template-columns:1fr; }
        }

        .form-group { display:flex; flex-direction:column; gap:5px; margin-bottom:12px; }
        .form-group label { font-size:0.72rem; font-weight:800; color:#666; text-transform:uppercase; letter-spacing:0.5px; }
        .form-group input,
        .form-group select {
            border:1.5px solid #e8e8e8; border-radius:10px;
            padding:10px 14px; font-size:0.88rem; font-family:'Nunito',sans-serif;
            color:#222; background:#fafafa;
            transition:border-color 0.2s, background 0.2s, box-shadow 0.2s;
            outline:none;
        }
        .form-group input:focus,
        .form-group select:focus {
            border-color:#0d5407; background:#fff;
            box-shadow:0 0 0 3px rgba(13,84,7,0.08);
        }

        /* Alert inside modal */
        .modal-alert {
            border-radius:10px; padding:11px 14px;
            font-size:0.82rem; font-weight:700;
            margin-bottom:16px; display:none;
            gap:8px; align-items:flex-start;
        }
        .modal-alert.show { display:flex; }
        .modal-alert.success { background:#ebfbee; color:#2f9e44; border:1.5px solid #b2f2bb; }
        .modal-alert.error   { background:#fff5f5; color:#c92a2a; border:1.5px solid #ffc9c9; }

        /* Modal Footer */
        .profile-modal-footer {
            padding:0 28px 24px;
            display:flex; gap:10px; justify-content:flex-end;
        }
        .btn-cancel {
            padding:10px 22px; border-radius:10px;
            border:1.5px solid #e0e0e0; background:#fff;
            color:#888; font-family:'Fredoka One',cursive;
            font-size:0.9rem; cursor:pointer;
            transition:background 0.2s;
        }
        .btn-cancel:hover { background:#f5f5f5; }
        .btn-save {
            padding:10px 26px; border-radius:10px;
            border:none; background:linear-gradient(135deg,#0d5407,#1f8c10);
            color:#fff; font-family:'Fredoka One',cursive;
            font-size:0.9rem; cursor:pointer;
            box-shadow:0 4px 14px rgba(13,84,7,0.25);
            transition:opacity 0.2s, transform 0.15s;
            display:flex; align-items:center; gap:7px;
        }
        .btn-save:hover { opacity:0.9; transform:translateY(-1px); }
        .btn-save:disabled { opacity:0.55; cursor:not-allowed; transform:none; }

        /* Loading spinner */
        .spinner { width:14px; height:14px; border:2px solid rgba(255,255,255,0.4); border-top-color:#fff; border-radius:50%; animation:spin 0.7s linear infinite; }
        @keyframes spin { to { transform:rotate(360deg); } }
    </style>
</head>
<body>

<!-- ══════════════════════════════════
     PROFILE EDIT MODAL
══════════════════════════════════ -->
<div class="profile-overlay" id="profileOverlay">
    <div class="profile-modal" id="profileModal">
        <!-- Header -->
        <div class="profile-modal-header">
            <div class="profile-modal-avatar"><i class="fas fa-user-edit"></i></div>
            <div>
                <div class="profile-modal-title">Edit Profile</div>
                <div class="profile-modal-sub">Update your personal information</div>
            </div>
            <button class="profile-modal-close" onclick="closeProfileModal()" title="Close"><i class="fas fa-times"></i></button>
        </div>

        <!-- Body -->
        <div class="profile-modal-body">
            <!-- Alert box -->
            <div class="modal-alert" id="modalAlert"></div>

            <!-- Loading state -->
            <div id="profileLoading" style="text-align:center;padding:40px 0;color:#bbb;">
                <div class="spinner" style="margin:0 auto 12px;width:28px;height:28px;border-width:3px;border-color:rgba(13,84,7,0.15);border-top-color:#0d5407;"></div>
                <div style="font-family:'Fredoka One',cursive;font-size:0.9rem;">Loading profile...</div>
            </div>

            <!-- Form (hidden until loaded) -->
            <div id="profileFormWrap" style="display:none;">
                <div class="form-section-label"><i class="fas fa-id-card"></i> Name</div>
                <div class="form-row cols-3">
                    <div class="form-group">
                        <label>First Name *</label>
                        <input type="text" id="pFname" placeholder="e.g. Juan">
                    </div>
                    <div class="form-group">
                        <label>Middle Name</label>
                        <input type="text" id="pMname" placeholder="e.g. Santos">
                    </div>
                    <div class="form-group">
                        <label>Last Name *</label>
                        <input type="text" id="pLname" placeholder="e.g. Dela Cruz">
                    </div>
                </div>

                <div class="form-section-label"><i class="fas fa-info-circle"></i> Personal Info</div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label>Age</label>
                        <input type="number" id="pAge" min="18" max="100" placeholder="e.g. 30">
                    </div>
                    <div class="form-group">
                        <label>Sex</label>
                        <select id="pSex">
                            <option value="">— Select —</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Prefer not to say">Prefer not to say</option>
                        </select>
                    </div>
                </div>

                <div class="form-section-label"><i class="fas fa-address-book"></i> Contact & Account</div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="text" id="pNumber" placeholder="e.g. 09XX XXX XXXX">
                    </div>
                    <div class="form-group">
                        <label>Email Address *</label>
                        <input type="email" id="pEmail" placeholder="e.g. juan@email.com">
                    </div>
                </div>
                <div class="form-row cols-1">
                    <div class="form-group">
                        <label>Username *</label>
                        <input type="text" id="pUname" placeholder="e.g. juandc_teacher">
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="profile-modal-footer" id="profileFooter" style="display:none;">
            <button class="btn-cancel" onclick="closeProfileModal()">Cancel</button>
            <button class="btn-save" id="btnSaveProfile" onclick="saveProfile()">
                <i class="fas fa-save"></i> Save Changes
            </button>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════
     SIDEBAR
══════════════════════════════════ -->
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
        <a href="teacher-dashboard.php" class="nav-item active">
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
        <a href="teacher-settings.php" class="nav-item">
            <div class="nav-icon"><i class="fas fa-cog"></i></div> Settings
        </a>
    </div>
    <div class="sidebar-footer">
        <!-- ✅ Clickable teacher profile button -->
        <div class="teacher-profile" onclick="openProfileModal()" title="Edit your profile">
            <div class="teacher-avatar"><i class="fas fa-user"></i></div>
            <div class="teacher-info-wrap">
                <div class="teacher-name-text" id="sidebarTeacherName" title="<?php echo htmlspecialchars($teacher_name); ?>"><?php echo htmlspecialchars($teacher_name); ?></div>
                <div class="teacher-role">Teacher · E-KINDER</div>
            </div>
            <div class="teacher-edit-hint"><i class="fas fa-pen"></i></div>
        </div>
        <a href="teacher-logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
    </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>

<!-- ══════════════════════════════════
     MAIN CONTENT
══════════════════════════════════ -->
<div class="main-wrap">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-home" style="color:#0d5407;margin-right:8px;font-size:0.9rem;"></i> Dashboard</div>
        <div class="topbar-date"><i class="far fa-calendar-alt" style="margin-right:5px;"></i><?php echo date('F j, Y'); ?></div>
    </div>

    <div class="main-content">

        <!-- GREETING -->
        <div class="greeting-banner">
            <div class="greeting-text">
                <div class="greeting-hello"><?php echo $greeting; ?>,</div>
                <div class="greeting-name" id="greetingName"><?php echo htmlspecialchars($teacher_name); ?>!</div>
                <div class="greeting-desc">Here's your students' activity at a glance.</div>
            </div>
            <div class="greeting-icon"><i class="fas fa-chart-bar"></i></div>
        </div>

        <!-- STATS -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-icon" style="background:linear-gradient(135deg,#0d5407,#1a7a0d);"><i class="fas fa-user-graduate"></i></div>
                <div>
                    <div class="stat-num"><?php echo $stat_students ?: '—'; ?></div>
                    <div class="stat-label">Total Students</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:linear-gradient(135deg,#1565C0,#1976D2);"><i class="fas fa-book-open"></i></div>
                <div>
                    <div class="stat-num"><?php echo $stat_lessons ?: '—'; ?></div>
                    <div class="stat-label">Total Lessons</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:linear-gradient(135deg,#f59e0b,#d97706);"><i class="fas fa-question-circle"></i></div>
                <div>
                    <div class="stat-num"><?php echo $stat_quizzes ?: '—'; ?></div>
                    <div class="stat-label">Total Quizzes</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background:linear-gradient(135deg,#0db9c4,#0891B2);"><i class="fas fa-scroll"></i></div>
                <div>
                    <div class="stat-num"><?php echo $stat_finals ?: '—'; ?></div>
                    <div class="stat-label">Final Exams</div>
                </div>
            </div>
        </div>

        <!-- CHARTS ROW 1 -->
        <div class="section-head">
            <div class="section-head-line"></div>
            <span class="section-head-text"><i class="fas fa-chart-line" style="margin-right:8px;"></i>Performance Overview</span>
            <div class="section-head-line"></div>
        </div>
        <div class="charts-row">
            <div class="chart-card">
                <div class="chart-card-title">Student Progress Over Time</div>
                <div class="chart-card-sub">Students with any quiz or exam activity — grouped by week from first record</div>
                <div class="chart-wrap"><canvas id="lineChart"></canvas></div>
            </div>
            <div class="chart-card">
                <div class="chart-card-title">Lesson Completion</div>
                <div class="chart-card-sub">Done · In Progress · Not Started — hover bars for per-lesson details</div>
                <div class="chart-wrap"><canvas id="doughnutChart"></canvas></div>
            </div>
        </div>

        <!-- CHARTS ROW 2 -->
        <div class="charts-row-2">
            <div class="chart-card">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px;">
                    <div class="chart-card-title">Average Score per Lesson</div>
                    <select id="sectionFilter" style="font-family:'Nunito',sans-serif;font-size:0.78rem;font-weight:700;padding:5px 10px;border:1.5px solid #e8e8e8;border-radius:8px;color:#555;background:#fff;outline:none;cursor:pointer;transition:border-color 0.2s;">
                        <option value="all">All Sections</option>
                        <option value="sec1">Section 1</option>
                        <option value="sec2">Section 2</option>
                    </select>
                </div>
                <div class="chart-card-sub">Combined avg of all quizzes &amp; final exams per lesson</div>
                <div class="chart-wrap"><canvas id="barChart"></canvas></div>
            </div>
            <div class="chart-card">
                <div class="chart-card-title">Top Performing Students</div>
                <div class="chart-card-sub">Top 5 · avg score across all quizzes &amp; final exams · updates as scores change</div>
                <div class="chart-wrap"><canvas id="hBarChart"></canvas></div>
            </div>
        </div>

        <!-- RECENT ACTIVITY -->
        <div class="section-head">
            <div class="section-head-line"></div>
            <span class="section-head-text"><i class="fas fa-clock" style="margin-right:8px;"></i>Recent Activity</span>
            <div class="section-head-line"></div>
        </div>
        <div class="table-card">
            <div class="table-card-head">
                <div>
                    <div class="table-card-title">Latest Student Activity</div>
                    <div class="table-card-sub">Most recent lesson interactions</div>
                </div>
            </div>
            <div class="table-scroll-hint"><i class="fas fa-arrows-left-right"></i> Swipe to see more</div>
            <div class="table-card-inner">
            <table id="activityTable">
                <thead>
                    <tr>
                        <th>Student</th><th>Quiz ID</th><th>Lesson</th><th>Score</th><th>Date</th>
                    </tr>
                </thead>
                <tbody id="activityBody"></tbody>
            </table>
            </div>
            <div class="empty-state" id="emptyActivity">
                <i class="fas fa-clock"></i><p>No recent activity yet.</p>
            </div>
        </div>

        <!-- STUDENT SUMMARY -->
        <div class="section-head">
            <div class="section-head-line"></div>
            <span class="section-head-text"><i class="fas fa-users" style="margin-right:8px;"></i>Student Summary</span>
            <div class="section-head-line"></div>
        </div>
        <div class="table-card">
            <div class="table-card-head">
                <div>
                    <div class="table-card-title">All Students Overview</div>
                    <div class="table-card-sub">Quick summary of each student's overall progress</div>
                </div>
            </div>
            <div class="table-scroll-hint"><i class="fas fa-arrows-left-right"></i> Swipe to see more</div>
            <div class="table-card-inner">
            <table id="summaryTable">
                <thead>
                    <tr>
                        <th>Student</th><th>Overall Progress</th><th>Lessons Done</th><th>Best Lesson</th><th>Needs Help</th><th>Section</th>
                    </tr>
                </thead>
                <tbody id="summaryBody"></tbody>
            </table>
            </div>
            <div class="empty-state" id="emptySummary">
                <i class="fas fa-users"></i><p>No student data yet.</p>
            </div>
        </div>

    </div>
</div>

<button class="mobile-toggle" id="mobileToggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>

<script>
/* ─── REAL DATA FROM PHP ─── */
const totalStudents    = <?php echo $stat_students; ?>;
const weeklyProgress   = { labels:['Week 1','Week 2','Week 3','Week 4','Week 5','Week 6'], data:<?php echo json_encode(array_values($weekly_progress_data)); ?> };
const completionData   = { completed:<?php echo $completion_done; ?>, inProgress:<?php echo $completion_inp; ?>, notStarted:<?php echo $completion_ns; ?> };
const lessonNames      = <?php echo json_encode(array_values($lesson_names)); ?>;
const lessonCompletion = <?php echo json_encode(array_values($lesson_completion)); ?>;
const lessonAvgAll     = <?php echo json_encode(array_values($lesson_avg_all)); ?>;
const lessonAvgSec1    = <?php echo json_encode(array_values($lesson_avg_sec1)); ?>;
const lessonAvgSec2    = <?php echo json_encode(array_values($lesson_avg_sec2)); ?>;
const topStudents      = <?php echo json_encode($top_students); ?>;
const recentActivity   = <?php echo json_encode($recentActivity, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
const studentSummary   = <?php echo json_encode($studentSummary, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;

/* ─── CHART DEFAULTS ─── */
Chart.defaults.font.family = "'Nunito', sans-serif";
Chart.defaults.font.weight = '700';
Chart.defaults.color       = '#aaa';
const COLORS = ['#f06595','#339af0','#e8a000','#40c057','#7950f2','#ff6b2b','#0db9c4','#e03131'];

/* helper: is mobile? */
const isMobile = () => window.innerWidth <= 768;

/* ══ CHART 1 — Student Progress Over Time ══ */
new Chart(document.getElementById('lineChart'), {
    type:'line',
    data:{ labels:weeklyProgress.labels, datasets:[{
        label:'Students with Progress', data:weeklyProgress.data,
        borderColor:'#0d5407', backgroundColor:'rgba(13,84,7,0.08)',
        borderWidth:2.5, pointBackgroundColor:'#0d5407',
        pointRadius:5, pointHoverRadius:7, tension:0.4, fill:true
    }]},
    options:{
        responsive:true, maintainAspectRatio:false,
        layout:{ padding:{ right:8, top:4 } },
        plugins:{
            legend:{display:false},
            tooltip:{ callbacks:{ label:ctx=>` ${ctx.parsed.y} student${ctx.parsed.y!==1?'s':''} with progress` } }
        },
        scales:{
            y:{ beginAtZero:true, max:Math.max(totalStudents,...weeklyProgress.data)+1, ticks:{stepSize:1,precision:0,font:{size:10}}, grid:{color:'#f0f0f0'} },
            x:{ grid:{display:false}, ticks:{font:{size:10}, maxRotation:0} }
        }
    }
});

/* ══ CHART 2 — Lesson Completion Stacked Bar ══ */
new Chart(document.getElementById('doughnutChart'), {
    type:'bar',
    data:{ labels:lessonNames, datasets:[
        { label:'Done',        data:lessonCompletion.map(l=>l.done),        backgroundColor:'#2da619', borderRadius:0, borderSkipped:false },
        { label:'In Progress', data:lessonCompletion.map(l=>l.in_progress), backgroundColor:'#f59f00', borderRadius:0, borderSkipped:false },
        { label:'Not Started', data:lessonCompletion.map(l=>l.not_started), backgroundColor:'#e0e0e0', borderRadius:0, borderSkipped:false }
    ]},
    options:{
        responsive:true, maintainAspectRatio:false,
        layout:{ padding:{ right:4, top:4 } },
        plugins:{
            legend:{
                position:'bottom',
                labels:{ padding:8, font:{size:9}, boxWidth:10 }
            },
            tooltip:{ callbacks:{
                title:ctx=>`Lesson: ${ctx[0].label}`,
                label:ctx=>` ${ctx.dataset.label}: ${ctx.parsed.y} student${ctx.parsed.y!==1?'s':''}`,
                afterBody:ctx=>{ const l=lessonCompletion[ctx[0].dataIndex]; return [`Total enrolled: ${l.total}`]; }
            }}
        },
        scales:{
            x:{ stacked:true, grid:{display:false}, ticks:{font:{size:9}, maxRotation:0, maxTicksLimit:8} },
            y:{ stacked:true, beginAtZero:true, ticks:{stepSize:1,precision:0,font:{size:10}}, grid:{color:'#f0f0f0'} }
        }
    }
});

/* ══ CHART 3 — Average Score per Lesson + Section Filter ══ */
let barChartInstance = null;
function buildBarChart(sec) {
    const data = sec==='sec1' ? lessonAvgSec1 : sec==='sec2' ? lessonAvgSec2 : lessonAvgAll;
    if (barChartInstance) barChartInstance.destroy();
    barChartInstance = new Chart(document.getElementById('barChart'), {
        type:'bar',
        data:{ labels:lessonNames, datasets:[{ label:'Avg. Score (%)', data, backgroundColor:COLORS, borderRadius:8, borderSkipped:false }] },
        options:{
            responsive:true, maintainAspectRatio:false,
            layout:{ padding:{ right:4, top:4 } },
            plugins:{
                legend:{display:false},
                tooltip:{ callbacks:{ label:ctx=>` Avg: ${ctx.parsed.y}%` } }
            },
            scales:{
                y:{ beginAtZero:true, max:100, ticks:{callback:v=>v+'%', font:{size:10}}, grid:{color:'#f0f0f0'} },
                x:{ grid:{display:false}, ticks:{font:{size:9}, maxRotation:0, maxTicksLimit:8} }
            }
        }
    });
}
buildBarChart('all');
document.getElementById('sectionFilter').addEventListener('change', function(){ buildBarChart(this.value); });

/* ══ CHART 4 — Top Performing Students ══ */
const topLabels = topStudents.map(s=>s.full_name);
const topData   = topStudents.map(s=>parseFloat(s.avg_pct)||0);
const topColors = topData.map(v=>v>=80?'#2da619':v>=50?'#f59f00':'#fa5252');
new Chart(document.getElementById('hBarChart'), {
    type:'bar',
    data:{ labels:topLabels, datasets:[{ label:'Avg Score (%)', data:topData, backgroundColor:topColors, borderRadius:6, borderSkipped:false }] },
    options:{
        indexAxis:'y', responsive:true, maintainAspectRatio:false,
        layout:{ padding:{ right:8, top:4 } },
        plugins:{
            legend:{display:false},
            tooltip:{ callbacks:{ label:ctx=>` ${ctx.parsed.x}% average score` } }
        },
        scales:{
            x:{ beginAtZero:true, max:100, ticks:{callback:v=>v+'%', font:{size:10}}, grid:{color:'#f0f0f0'} },
            y:{ grid:{display:false}, ticks:{font:{size:10}, mirror:false} }
        }
    }
});

/* ══ TABLES ══ */
function getInitials(name){ return name.split(' ').map(w=>w[0]).join('').substring(0,2).toUpperCase(); }
function esc(str){ return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

/* ── Latest Student Activity ── */
const actBody  = document.getElementById('activityBody');
const emptyAct = document.getElementById('emptyActivity');
if (recentActivity.length) {
    emptyAct.style.display = 'none';
    recentActivity.forEach(r => {
        const scoreColor = r.score >= 80 ? '#2da619' : r.score >= 50 ? '#f59f00' : '#fa5252';
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <div class="student-info">
                    <div class="student-av">${getInitials(r.name)}</div>
                    <strong>${esc(r.name)}</strong>
                </div>
            </td>
            <td>
                <span style="font-family:'Fredoka One',cursive;color:#888;font-size:0.82rem;">#${r.quiz_id}</span>
                <div style="font-size:0.72rem;color:#bbb;font-weight:700;margin-top:1px;">${esc(r.quiz_name)}</div>
            </td>
            <td><span class="badge-lesson">${esc(r.lesson)}</span></td>
            <td><strong style="font-family:'Fredoka One',cursive;color:${scoreColor};font-size:0.95rem;">${r.score}<span style="color:#ccc;font-size:0.75rem;">/100</span></strong></td>
            <td style="color:#aaa;font-size:0.8rem;">${esc(r.date)}</td>`;
        actBody.appendChild(tr);
    });
}

/* ── All Students Overview ── */
const sumBody  = document.getElementById('summaryBody');
const emptySum = document.getElementById('emptySummary');
if (studentSummary.length) {
    emptySum.style.display = 'none';
    studentSummary.forEach(s => {
        const pct      = s.progress;
        const hasData  = pct > 0;
        const pctColor  = pct >= 80 ? '#2da619' : pct >= 50 ? '#f59f00' : '#fa5252';
        const fillColor = pct >= 80 ? 'var(--green-dark)' : pct >= 50 ? '#f59f00' : '#fa5252';

        // Overall Progress cell
        let progressCell;
        if (!hasData) {
            progressCell = `<span style="font-family:'Fredoka One',cursive;font-size:0.78rem;color:#ccc;">
                <i class="fas fa-hourglass" style="font-size:0.65rem;margin-right:4px;"></i>Not Yet Started
            </span>`;
        } else {
            progressCell = `<div class="progress-sm">
                <div class="progress-sm-bar"><div class="progress-sm-fill" style="width:${pct}%;background:${fillColor};"></div></div>
                <span class="progress-sm-pct" style="color:${pctColor};">${pct}%</span>
            </div>`;
        }

        // Needs Help badge
        let needsHelpCell;
        if (!hasData) {
            needsHelpCell = `<span style="color:#ccc;font-family:'Fredoka One',cursive;font-size:0.78rem;">—</span>`;
        } else if (s.needsHelp) {
            needsHelpCell = `<span class="badge-lesson" style="background:#fff0f6;color:#e03131;border:1.5px solid #ffc9c9;">
                <i class="fas fa-triangle-exclamation" style="font-size:0.6rem;"></i> Needs Help
            </span>`;
        } else {
            needsHelpCell = `<span class="badge-lesson" style="background:#ebfbee;color:#2da619;">
                <i class="fas fa-circle-check" style="font-size:0.6rem;"></i> On Track
            </span>`;
        }

        const bestLessonCell = s.bestLesson !== '—'
            ? `<span class="badge-lesson" style="background:#ebfbee;color:#40c057;">${esc(s.bestLesson)}</span>`
            : `<span style="color:#ccc;font-family:'Fredoka One',cursive;font-size:0.78rem;">—</span>`;

        // Section badge
        let sectionCell;
        if (s.sectionId == 1)      sectionCell = `<span class="badge-lesson" style="background:#e7f5ff;color:#1565C0;">Section 1</span>`;
        else if (s.sectionId == 2) sectionCell = `<span class="badge-lesson" style="background:#f3e5f5;color:#6B21A8;">Section 2</span>`;
        else                       sectionCell = `<span class="badge-lesson" style="background:#f5f5f5;color:#aaa;">Unassigned</span>`;

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <div class="student-info">
                    <div class="student-av">${getInitials(s.name)}</div>
                    <strong>${esc(s.name)}</strong>
                </div>
            </td>
            <td>${progressCell}</td>
            <td><strong>${s.lessonsDone} / 8</strong></td>
            <td>${bestLessonCell}</td>
            <td>${needsHelpCell}</td>
            <td>${sectionCell}</td>`;
        sumBody.appendChild(tr);
    });
}

/* ─── MOBILE SIDEBAR ─── */
function toggleSidebar(){
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const isOpen = sidebar.classList.toggle('open');
    backdrop.style.display = isOpen ? 'block' : 'none';
}
document.addEventListener('click',function(e){
    const sidebar=document.getElementById('sidebar'),toggle=document.getElementById('mobileToggle');
    if(window.innerWidth<=768&&!sidebar.contains(e.target)&&!toggle.contains(e.target)){
        sidebar.classList.remove('open');
        document.getElementById('sidebarBackdrop').style.display='none';
    }
});

/* ══════════════════════════════════════════════
   PROFILE MODAL LOGIC
══════════════════════════════════════════════ */

function openProfileModal(){
    const overlay=document.getElementById('profileOverlay');
    overlay.classList.add('active');
    document.body.style.overflow='hidden';
    loadProfile();
}

function closeProfileModal(){
    document.getElementById('profileOverlay').classList.remove('active');
    document.body.style.overflow='';
    hideAlert();
}

// Close when clicking outside the modal
document.getElementById('profileOverlay').addEventListener('click', function(e){
    if(e.target === this) closeProfileModal();
});

// ESC key closes modal
document.addEventListener('keydown', function(e){
    if(e.key==='Escape') closeProfileModal();
});

function showAlert(type, message){
    const el=document.getElementById('modalAlert');
    el.className='modal-alert show '+type;
    el.innerHTML='<i class="fas fa-'+(type==='success'?'check-circle':'exclamation-circle')+'"></i> '+message;
}
function hideAlert(){
    document.getElementById('modalAlert').className='modal-alert';
}

function loadProfile(){
    // Show loading, hide form
    document.getElementById('profileLoading').style.display='block';
    document.getElementById('profileFormWrap').style.display='none';
    document.getElementById('profileFooter').style.display='none';
    hideAlert();

    fetch('teacher-dashboard.php?action=get_profile')
        .then(r=>r.json())
        .then(res=>{
            document.getElementById('profileLoading').style.display='none';
            if(!res.success){
                showAlert('error', res.message || 'Could not load profile.');
                return;
            }
            const d=res.data;
            document.getElementById('pFname').value  = d.teacher_fname   || '';
            document.getElementById('pMname').value  = d.teacher_mname   || '';
            document.getElementById('pLname').value  = d.teacher_lname   || '';
            document.getElementById('pAge').value    = d.teacher_age     || '';
            document.getElementById('pSex').value    = d.teacher_sex     || '';
            document.getElementById('pNumber').value = d.teacher_number  || '';
            document.getElementById('pEmail').value  = d.teacher_email   || '';
            document.getElementById('pUname').value  = d.teacher_uname   || '';

            document.getElementById('profileFormWrap').style.display='block';
            document.getElementById('profileFooter').style.display='flex';
        })
        .catch(()=>{
            document.getElementById('profileLoading').style.display='none';
            showAlert('error','Network error. Could not load profile.');
        });
}

function saveProfile(){
    hideAlert();
    const btn=document.getElementById('btnSaveProfile');
    btn.disabled=true;
    btn.innerHTML='<div class="spinner"></div> Saving...';

    const body=new URLSearchParams({
        action:         'update_profile',
        teacher_fname:  document.getElementById('pFname').value.trim(),
        teacher_mname:  document.getElementById('pMname').value.trim(),
        teacher_lname:  document.getElementById('pLname').value.trim(),
        teacher_age:    document.getElementById('pAge').value.trim(),
        teacher_sex:    document.getElementById('pSex').value,
        teacher_number: document.getElementById('pNumber').value.trim(),
        teacher_email:  document.getElementById('pEmail').value.trim(),
        teacher_uname:  document.getElementById('pUname').value.trim(),
    });

    fetch('teacher-dashboard.php', { method:'POST', body })
        .then(r=>r.json())
        .then(res=>{
            btn.disabled=false;
            btn.innerHTML='<i class="fas fa-save"></i> Save Changes';
            if(res.success){
                showAlert('success', res.message);
                // Update sidebar name and greeting dynamically
                if(res.new_name){
                    document.getElementById('sidebarTeacherName').textContent = res.new_name;
                    document.getElementById('greetingName').textContent = res.new_name + '!';
                }
                // Auto-close after 1.5s
                setTimeout(closeProfileModal, 1500);
            } else {
                showAlert('error', res.message || 'Update failed. Please try again.');
            }
        })
        .catch(()=>{
            btn.disabled=false;
            btn.innerHTML='<i class="fas fa-save"></i> Save Changes';
            showAlert('error','Network error. Please try again.');
        });
}
</script>
</body>
</html>