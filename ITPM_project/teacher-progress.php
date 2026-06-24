<?php
session_start();
if (!isset($_SESSION['teacher_logged_in']) || !$_SESSION['teacher_logged_in']) {
    header('Location: teacher-login.php');
    exit;
}
$teacher_name = $_SESSION['teacher_name'] ?? 'Teacher';

// ── DB Connection ──
$conn = new mysqli('localhost', 'root', '', 'kinder_db');
if ($conn->connect_error) die('Connection failed: ' . $conn->connect_error);

// ── Fetch all lessons ordered by lesson_id ──
$lessons_result = $conn->query("SELECT lesson_id, lesson_name FROM lessons ORDER BY lesson_id ASC");
$lessons = [];
while ($row = $lessons_result->fetch_assoc()) {
    $lessons[] = $row;
}

// ── Total students ──
$total_students = (int)$conn->query("SELECT COUNT(*) as cnt FROM students")->fetch_assoc()['cnt'];

// ── Per-lesson stats based on final_exam_result ──
// Done     = has a record in final_exam_result for this lesson
// In Prog  = has activity in student_activity_progress for this lesson but NO final exam yet
// Not Started = neither
$lesson_stats = [];
foreach ($lessons as $lesson) {
    $lid = (int)$lesson['lesson_id'];

    $done = (int)$conn->query(
        "SELECT COUNT(DISTINCT student_id) as cnt FROM final_exam_result WHERE lesson_id = $lid"
    )->fetch_assoc()['cnt'];

    $inp = (int)$conn->query("
        SELECT COUNT(DISTINCT sap.student_id) as cnt
        FROM student_activity_progress sap
        JOIN quizzes q ON q.quizzes_id = sap.quizzes_id
        WHERE q.lesson_id = $lid
          AND sap.student_id NOT IN (SELECT student_id FROM final_exam_result WHERE lesson_id = $lid)
    ")->fetch_assoc()['cnt'];

    $ns  = max(0, $total_students - $done - $inp);
    $pct = $total_students > 0 ? round(($done / $total_students) * 100) : 0;

    $lesson_stats[$lid] = ['done'=>$done,'inp'=>$inp,'ns'=>$ns,'pct'=>$pct];
}

// ── Per-lesson student list for modal ──
$lesson_students = [];
foreach ($lessons as $lesson) {
    $lid  = (int)$lesson['lesson_id'];
    $rows = [];

    // Done students — best score per student from final_exam_result
    $q = $conn->query("
        SELECT s.student_id, s.student_fname, s.student_lname, s.section_id,
               MAX(f.score) as best_score,
               MAX(f.date_time_completed) as last_answered,
               'done' as status
        FROM final_exam_result f
        JOIN students s ON s.student_id = f.student_id
        WHERE f.lesson_id = $lid
        GROUP BY s.student_id, s.student_fname, s.student_lname, s.section_id
    ");
    while ($r = $q->fetch_assoc()) $rows[] = $r;

    // In Progress — has activity but no final exam
    $q2 = $conn->query("
        SELECT s.student_id, s.student_fname, s.student_lname, s.section_id,
               MAX(sap.score) as best_score,
               MAX(sap.updated_at) as last_answered,
               'in_progress' as status
        FROM student_activity_progress sap
        JOIN quizzes q ON q.quizzes_id = sap.quizzes_id
        JOIN students s ON s.student_id = sap.student_id
        WHERE q.lesson_id = $lid
          AND sap.student_id NOT IN (SELECT student_id FROM final_exam_result WHERE lesson_id = $lid)
        GROUP BY s.student_id, s.student_fname, s.student_lname, s.section_id
    ");
    while ($r = $q2->fetch_assoc()) $rows[] = $r;

    // Not Started
    $q3 = $conn->query("
        SELECT s.student_id, s.student_fname, s.student_lname, s.section_id,
               NULL as best_score, NULL as last_answered, 'not_started' as status
        FROM students s
        WHERE s.student_id NOT IN (SELECT student_id FROM final_exam_result WHERE lesson_id = $lid)
          AND s.student_id NOT IN (
              SELECT DISTINCT sap.student_id
              FROM student_activity_progress sap
              JOIN quizzes q ON q.quizzes_id = sap.quizzes_id
              WHERE q.lesson_id = $lid
          )
    ");
    while ($r = $q3->fetch_assoc()) $rows[] = $r;

    $lesson_students[$lid] = $rows;
}

// ── Top Performers: true overall average of ALL activity + exam scores combined ──
$top_q = $conn->query("
    SELECT
        s.student_id,
        s.student_fname,
        s.student_lname,
        s.section_id,
        ROUND(
            (
                COALESCE((SELECT SUM(sap.score) FROM student_activity_progress sap WHERE sap.student_id = s.student_id), 0)
                +
                COALESCE((SELECT SUM(fe.score) FROM final_exam_result fe WHERE fe.student_id = s.student_id), 0)
            )
            /
            NULLIF(
                (
                    COALESCE((SELECT COUNT(*) FROM student_activity_progress sap WHERE sap.student_id = s.student_id), 0)
                    +
                    COALESCE((SELECT COUNT(*) FROM final_exam_result fe WHERE fe.student_id = s.student_id), 0)
                ), 0
            )
        , 1) as avg_score,
        (SELECT COUNT(DISTINCT lesson_id) FROM final_exam_result WHERE student_id = s.student_id) as lessons_done
    FROM students s
    ORDER BY avg_score DESC
    LIMIT 10
");
$top_students = [];
while ($r = $top_q->fetch_assoc()) {
    if ($r['avg_score'] > 0) $top_students[] = $r;
}

$conn->close();

// ── Lesson display config ──
$lesson_config = [
    'letters'     => ['icon'=>'fa-font',          'tag'=>'Alphabet', 'desc'=>'Learn the alphabet from A to Z with fun lessons.',       'cc'=>'c1'],
    'shapes'      => ['icon'=>'fa-shapes',         'tag'=>'Geometry', 'desc'=>'Identify and learn different geometric shapes.',         'cc'=>'c2'],
    'animals'     => ['icon'=>'fa-paw',            'tag'=>'Science',  'desc'=>'Discover animals and the sounds they make.',             'cc'=>'c3'],
    'colors'      => ['icon'=>'fa-palette',        'tag'=>'Art',      'desc'=>'Learn to recognize and name different colors.',          'cc'=>'c4'],
    'numbers'     => ['icon'=>'fa-calculator',     'tag'=>'Math',     'desc'=>'Practice counting and number recognition.',              'cc'=>'c5'],
    'heroes'      => ['icon'=>'fa-medal',          'tag'=>'Filipino', 'desc'=>'Meet brave Filipino heroes who shaped our country!',     'cc'=>'c6'],
    'body'        => ['icon'=>'fa-person',         'tag'=>'Health',   'desc'=>'Identify and learn the basic parts of the body.',        'cc'=>'c7'],
    'motorskills' => ['icon'=>'fa-hand-sparkles',  'tag'=>'Skills',   'desc'=>'Develop hand-eye coordination and fine motor skills.',   'cc'=>'c8'],
];
$display_names = [
    'letters'=>'Letters','shapes'=>'Shapes','animals'=>'Animals','colors'=>'Colors',
    'numbers'=>'Numbers','heroes'=>'National Heroes','body'=>'Human Body','motorskills'=>'Motor Skills'
];
$color_classes = ['c1','c2','c3','c4','c5','c6','c7','c8'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Progress Overview — E-KINDER</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Fredoka+One&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--green-dark:#0d5407;--green-mid:#1a7a0d;--sidebar-w:260px;--nav-h:64px;--cream:#f7f9f4;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Nunito',sans-serif;background:var(--cream);min-height:100vh;display:flex;overflow-x:hidden;max-width:100vw;}

        /* SIDEBAR */
        .sidebar{width:var(--sidebar-w);background:var(--green-dark);min-height:100vh;position:fixed;top:0;left:0;display:flex;flex-direction:column;z-index:200;transition:transform 0.3s ease;}
        .sidebar-brand{padding:28px 24px 20px;display:flex;align-items:center;gap:12px;border-bottom:1px solid rgba(255,255,255,0.08);}
        .sidebar-brand-icon{width:44px;height:44px;background:rgba(255,255,255,0.12);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;color:#fff;border:1.5px solid rgba(255,255,255,0.15);flex-shrink:0;}
        .sidebar-brand-text{font-family:'Fredoka One',cursive;font-size:1.4rem;color:#fff;letter-spacing:1px;}
        .sidebar-brand-sub{font-size:0.68rem;color:rgba(255,255,255,0.5);font-weight:700;letter-spacing:0.5px;}
        .sidebar-section-label{font-size:0.65rem;font-weight:800;letter-spacing:1.5px;color:rgba(255,255,255,0.35);text-transform:uppercase;padding:20px 24px 8px;}
        .sidebar-nav{flex:1;padding:8px 12px;}
        .nav-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:12px;color:rgba(255,255,255,0.65);font-family:'Fredoka One',cursive;font-size:0.95rem;transition:background 0.2s,color 0.2s,transform 0.15s;text-decoration:none;margin-bottom:2px;}
        .nav-item:hover{background:rgba(255,255,255,0.08);color:#fff;transform:translateX(3px);}
        .nav-item.active{background:rgba(255,255,255,0.15);color:#fff;}
        .nav-item .nav-icon{width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:0.9rem;background:rgba(255,255,255,0.08);flex-shrink:0;transition:background 0.2s;}
        .nav-item.active .nav-icon,.nav-item:hover .nav-icon{background:rgba(255,255,255,0.18);}
        .sidebar-footer{padding:16px 12px;border-top:1px solid rgba(255,255,255,0.08);}
        .teacher-profile{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;background:rgba(255,255,255,0.07);margin-bottom:8px;}
        .teacher-avatar{width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,0.2);display:flex;align-items:center;justify-content:center;font-size:0.9rem;color:#fff;flex-shrink:0;}
        .teacher-name-text{font-family:'Fredoka One',cursive;font-size:0.88rem;color:#fff;}
        .teacher-role{font-size:0.68rem;color:rgba(255,255,255,0.45);font-weight:700;}
        .btn-logout{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;padding:9px;background:rgba(255,100,100,0.15);border:1.5px solid rgba(255,100,100,0.25);border-radius:10px;color:#ff8a8a;font-family:'Fredoka One',cursive;font-size:0.85rem;cursor:pointer;text-decoration:none;transition:background 0.2s,color 0.2s;}
        .btn-logout:hover{background:rgba(255,100,100,0.25);color:#ffb3b3;}

        /* MAIN */
        .main-wrap{margin-left:var(--sidebar-w);flex:1;display:flex;flex-direction:column;min-height:100vh;min-width:0;overflow-x:hidden;width:calc(100% - var(--sidebar-w));}
        .topbar{height:var(--nav-h);background:#fff;border-bottom:1px solid #f0f0f0;display:flex;align-items:center;padding:0 32px;gap:16px;position:sticky;top:0;z-index:100;box-shadow:0 2px 12px rgba(0,0,0,0.04);}
        .topbar-title{font-family:'Fredoka One',cursive;font-size:1.15rem;color:var(--green-dark);flex:1;}
        .topbar-date{font-size:0.8rem;color:#aaa;font-weight:700;white-space:nowrap;}
        .main-content{padding:32px;flex:1;overflow-x:hidden;}

        /* BANNER */
        .page-banner{background:linear-gradient(135deg,#0d5407 0%,#1f8c10 60%,#2da619 100%);border-radius:24px;padding:28px 32px;display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;position:relative;overflow:hidden;box-shadow:0 8px 28px rgba(13,84,7,0.2);}
        .page-banner::before{content:'';position:absolute;top:-60px;right:-60px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,0.05);}
        .banner-title{font-family:'Fredoka One',cursive;font-size:1.7rem;color:#fff;margin-bottom:4px;position:relative;z-index:1;}
        .banner-sub{font-size:0.85rem;color:rgba(255,255,255,0.65);font-weight:600;position:relative;z-index:1;}
        .banner-icon{width:60px;height:60px;background:rgba(255,255,255,0.12);border-radius:18px;display:flex;align-items:center;justify-content:center;font-size:1.5rem;color:#fff;border:1.5px solid rgba(255,255,255,0.2);position:relative;z-index:1;}

        /* SECTION HEAD */
        .section-head{display:flex;align-items:center;gap:14px;margin-bottom:20px;}
        .section-head-line{flex:1;height:1.5px;background:#e8e8e8;}
        .section-head-text{font-family:'Fredoka One',cursive;font-size:0.85rem;color:#ccc;letter-spacing:2.5px;white-space:nowrap;text-transform:uppercase;}

        /* LESSON CARDS */
        .cards-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;margin-bottom:40px;}
        @media(max-width:1200px){.cards-grid{grid-template-columns:repeat(2,1fr);}}
        @media(max-width:600px){.cards-grid{grid-template-columns:1fr;}}
        .lesson-card{background:#fff;border-radius:22px;padding:0;cursor:pointer;display:flex;flex-direction:column;overflow:hidden;border:2px solid #f0f0f0;box-shadow:0 4px 18px rgba(0,0,0,0.06);transition:transform 0.25s cubic-bezier(.34,1.56,.64,1),box-shadow 0.25s,border-color 0.2s;animation:cardIn 0.5s ease both;}
        .lesson-card:hover{transform:translateY(-8px) scale(1.02);box-shadow:0 20px 48px rgba(0,0,0,0.12);border-color:var(--accent);}
        .lesson-card:active{transform:scale(0.97);}
        .card-strip{height:6px;background:var(--accent);flex-shrink:0;}
        .card-icon-area{padding:24px 20px 16px;display:flex;align-items:flex-start;gap:16px;}
        .card-icon-box{width:52px;height:52px;border-radius:16px;flex-shrink:0;background:var(--icon-bg);display:flex;align-items:center;justify-content:center;font-size:1.3rem;color:var(--accent);box-shadow:0 4px 14px var(--icon-shadow);transition:transform 0.3s cubic-bezier(.34,1.56,.64,1);}
        .lesson-card:hover .card-icon-box{transform:scale(1.12) rotate(-6deg);}
        .card-text{flex:1;}
        .card-title{font-family:'Fredoka One',cursive;font-size:1.1rem;color:#1a1a1a;margin-bottom:4px;}
        .card-desc{font-size:0.75rem;color:#999;font-weight:600;line-height:1.5;}
        .card-footer-strip{margin-top:auto;padding:14px 20px;border-top:1.5px solid #f5f5f5;}
        .card-tag-row{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;}
        .card-tag{font-size:0.68rem;font-weight:800;color:var(--accent);text-transform:uppercase;letter-spacing:1px;background:var(--icon-bg);padding:3px 10px;border-radius:20px;}
        .card-arrow{width:28px;height:28px;border-radius:50%;background:var(--icon-bg);border:none;display:flex;align-items:center;justify-content:center;color:var(--accent);font-size:0.7rem;cursor:pointer;transition:background 0.2s,transform 0.2s;}
        .lesson-card:hover .card-arrow{background:var(--accent);color:#fff;transform:translateX(2px);}
        .card-prog-bar{height:5px;background:#f0f0f0;border-radius:99px;overflow:hidden;margin-bottom:8px;}
        .card-prog-fill{height:100%;border-radius:99px;background:var(--accent);transition:width 1s cubic-bezier(.34,1.56,.64,1);}
        .card-prog-stats{display:flex;justify-content:space-between;}
        .prog-stat{text-align:center;}
        .prog-stat-num{font-family:'Fredoka One',cursive;font-size:0.85rem;color:#1a1a2e;}
        .prog-stat-label{font-size:0.6rem;color:#bbb;font-weight:700;}
        @keyframes cardIn{from{opacity:0;transform:translateY(30px) scale(0.92);}to{opacity:1;transform:translateY(0) scale(1);}}
        .lesson-card:nth-child(1){animation-delay:.04s}.lesson-card:nth-child(2){animation-delay:.08s}
        .lesson-card:nth-child(3){animation-delay:.12s}.lesson-card:nth-child(4){animation-delay:.16s}
        .lesson-card:nth-child(5){animation-delay:.20s}.lesson-card:nth-child(6){animation-delay:.24s}
        .lesson-card:nth-child(7){animation-delay:.28s}.lesson-card:nth-child(8){animation-delay:.32s}
        .c1{--accent:#f06595;--icon-bg:#fff0f6;--icon-shadow:rgba(240,101,149,0.2);}
        .c2{--accent:#339af0;--icon-bg:#e7f5ff;--icon-shadow:rgba(51,154,240,0.2);}
        .c3{--accent:#e8a000;--icon-bg:#fff9db;--icon-shadow:rgba(232,160,0,0.2);}
        .c4{--accent:#40c057;--icon-bg:#ebfbee;--icon-shadow:rgba(64,192,87,0.2);}
        .c5{--accent:#7950f2;--icon-bg:#f3f0ff;--icon-shadow:rgba(121,80,242,0.2);}
        .c6{--accent:#ff6b2b;--icon-bg:#fff4e6;--icon-shadow:rgba(255,107,43,0.2);}
        .c7{--accent:#0db9c4;--icon-bg:#e3fafc;--icon-shadow:rgba(13,185,196,0.2);}
        .c8{--accent:#e03131;--icon-bg:#fff5f5;--icon-shadow:rgba(224,49,49,0.2);}

        /* TOP PERFORMERS */
        .table-card{background:#fff;border-radius:20px;box-shadow:0 3px 14px rgba(0,0,0,0.05);border:1.5px solid #f0f0f0;overflow:hidden;}
        .table-card-head{padding:18px 24px 14px;border-bottom:1px solid #f5f5f5;}
        .table-card-title{font-family:'Fredoka One',cursive;font-size:1rem;color:#1a1a2e;}
        .table-card-sub{font-size:0.72rem;color:#bbb;font-weight:700;}
        .table-scroll-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
        .table-scroll-hint{display:none;font-size:0.7rem;color:#bbb;font-weight:700;text-align:right;padding:6px 16px 0;}
        .table-scroll-hint i{margin-right:3px;}
        .table-card table{width:100%;border-collapse:collapse;min-width:500px;}
        .table-card thead tr{background:#f8faf8;border-bottom:2px solid #f0f0f0;}
        .table-card thead th{padding:12px 20px;font-family:'Fredoka One',cursive;font-size:0.78rem;color:#888;text-transform:uppercase;letter-spacing:1px;font-weight:400;white-space:nowrap;}
        .table-card tbody tr{border-bottom:1px solid #f5f5f5;transition:background 0.15s;}
        .table-card tbody tr:last-child{border-bottom:none;}
        .table-card tbody tr:hover{background:#f9fdf9;}
        .table-card tbody td{padding:12px 20px;font-size:0.85rem;font-weight:600;color:#2d2d2d;vertical-align:middle;white-space:nowrap;}
        .empty-state{text-align:center;padding:48px 24px;color:#ddd;}
        .empty-state i{font-size:2.2rem;margin-bottom:10px;display:block;}
        .empty-state p{font-family:'Fredoka One',cursive;font-size:0.95rem;}
        .rank-badge{width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'Fredoka One',cursive;font-size:0.8rem;color:#fff;}
        .progress-sm{display:flex;align-items:center;gap:8px;}
        .progress-sm-bar{flex:1;height:6px;background:#f0f0f0;border-radius:99px;overflow:hidden;}
        .progress-sm-fill{height:100%;border-radius:99px;background:var(--green-dark);}
        .progress-sm-pct{font-family:'Fredoka One',cursive;font-size:0.78rem;color:var(--green-dark);white-space:nowrap;}
        .section-badge{display:inline-block;padding:2px 9px;border-radius:12px;font-size:0.68rem;font-weight:800;}
        .sec-1{background:#e7f5ff;color:#1971c2;}
        .sec-2{background:#fff0f6;color:#c2255c;}
        .sec-0{background:#f8f9fa;color:#868e96;}

        /* MOBILE TOGGLE */
        .mobile-toggle{display:none;position:fixed;top:12px;right:16px;width:44px;height:44px;background:var(--green-dark);color:#fff;border:none;border-radius:50%;font-size:1rem;cursor:pointer;z-index:400;box-shadow:0 4px 16px rgba(13,84,7,0.35);align-items:center;justify-content:center;}
        /* SIDEBAR BACKDROP */
        .sidebar-backdrop{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:199;}

        /* PHONE (≤768px) */
        @media(max-width:768px){
            .sidebar{transform:translateX(-100%);}
            .sidebar.open{transform:translateX(0);}
            .main-wrap{margin-left:0;width:100%;}
            .mobile-toggle{display:flex;}
            .topbar{padding:0 16px;padding-right:68px;}
            .topbar-date{display:none;}
            .main-content{padding:16px;}
            .page-banner{padding:20px;margin-bottom:18px;border-radius:18px;}
            .banner-title{font-size:1.3rem;}
            .banner-sub{font-size:0.78rem;}
            .banner-icon{width:48px;height:48px;font-size:1.2rem;}
            .cards-grid{grid-template-columns:1fr;gap:14px;margin-bottom:24px;}
            .card-icon-area{padding:18px 16px 12px;}
            .card-footer-strip{padding:12px 16px;}
            .table-card{margin-bottom:24px;}
            .table-scroll-hint{display:block;}
            .table-card-head{padding:14px 16px 10px;}
            .table-card tbody td{padding:10px 14px;font-size:0.8rem;}
            .table-card thead th{padding:10px 14px;}
            .modal-box{border-radius:18px;max-height:95vh;}
            .modal-filters{gap:8px;}
            .filter-date-wrap input[type=date]{width:110px;}
            .modal-table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
            .modal-table{min-width:580px;}
        }

        /* TABLET (769px–1024px) */
        @media(min-width:769px) and (max-width:1024px){
            .main-content{padding:20px 24px;}
            .cards-grid{grid-template-columns:repeat(2,1fr);gap:16px;}
            .table-scroll-hint{display:block;}
        }

        /* MODAL */
        .modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:500;align-items:center;justify-content:center;padding:20px;}
        .modal-overlay.active{display:flex;}
        .modal-box{background:#fff;border-radius:24px;width:100%;max-width:780px;max-height:88vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.2);animation:modalIn 0.3s cubic-bezier(.34,1.56,.64,1);}
        @keyframes modalIn{from{opacity:0;transform:scale(0.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);}}
        .modal-header{padding:20px 24px 16px;border-bottom:1.5px solid #f0f0f0;display:flex;align-items:center;gap:14px;}
        .modal-header-icon{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;}
        .modal-header-title{font-family:'Fredoka One',cursive;font-size:1.15rem;color:#1a1a2e;}
        .modal-header-sub{font-size:0.72rem;color:#aaa;font-weight:700;}
        .modal-close{margin-left:auto;width:34px;height:34px;border-radius:50%;border:none;background:#f5f5f5;color:#888;font-size:0.85rem;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background 0.2s;flex-shrink:0;}
        .modal-close:hover{background:#e0e0e0;color:#333;}
        .modal-filters{padding:14px 24px;border-bottom:1px solid #f5f5f5;display:flex;gap:10px;flex-wrap:wrap;align-items:center;}
        .filter-select{padding:7px 14px;border-radius:20px;border:1.5px solid #e0e0e0;background:#fff;font-family:'Fredoka One',cursive;font-size:0.78rem;color:#666;cursor:pointer;outline:none;transition:border-color 0.2s,box-shadow 0.2s;appearance:none;-webkit-appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%23aaa' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;padding-right:32px;}
        .filter-select:focus{border-color:var(--modal-accent,#0d5407);box-shadow:0 0 0 3px rgba(13,84,7,0.1);}
        .filter-date-wrap{display:flex;align-items:center;gap:6px;background:#f8faf8;border:1.5px solid #e8e8e8;border-radius:20px;padding:4px 12px 4px 10px;}
        .filter-date-wrap .date-label{font-family:'Fredoka One',cursive;font-size:0.72rem;color:#aaa;white-space:nowrap;}
        .filter-date-wrap input[type=date]{border:none;background:transparent;font-family:'Nunito',sans-serif;font-size:0.78rem;font-weight:700;color:#555;outline:none;cursor:pointer;width:130px;}
        .filter-date-wrap input[type=date]::-webkit-calendar-picker-indicator{opacity:0.5;cursor:pointer;}
        .filter-spacer{flex:1;}
        .btn-refresh{display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:20px;border:1.5px solid #e0e0e0;background:#fff;font-family:'Fredoka One',cursive;font-size:0.78rem;color:#888;cursor:pointer;transition:all 0.2s;white-space:nowrap;}
        .btn-refresh:hover{background:var(--modal-accent,#0d5407);border-color:var(--modal-accent,#0d5407);color:#fff;}
        .btn-refresh i{font-size:0.72rem;}
        .modal-body{overflow-y:auto;flex:1;}
        .modal-table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;}
        .modal-table{width:100%;border-collapse:collapse;min-width:580px;}
        .modal-table thead tr{background:#f8faf8;position:sticky;top:0;z-index:2;}
        .modal-table thead th{padding:11px 20px;font-family:'Fredoka One',cursive;font-size:0.75rem;color:#999;text-transform:uppercase;letter-spacing:1px;font-weight:400;border-bottom:1.5px solid #f0f0f0;}
        .modal-table tbody tr{border-bottom:1px solid #f8f8f8;transition:background 0.15s;}
        .modal-table tbody tr:hover{background:#fafafa;}
        .modal-table tbody td{padding:12px 20px;font-size:0.83rem;font-weight:600;color:#2d2d2d;}
        .status-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:20px;font-size:0.7rem;font-weight:800;text-transform:uppercase;letter-spacing:0.5px;}
        .status-done{background:#ebfbee;color:#2f9e44;}
        .status-inp{background:#fff9db;color:#e67700;}
        .status-ns{background:#f8f9fa;color:#aaa;}
        .modal-empty{text-align:center;padding:40px 24px;color:#ccc;font-family:'Fredoka One',cursive;font-size:0.95rem;}
        .modal-empty i{font-size:2rem;display:block;margin-bottom:8px;}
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
        <a href="teacher-progress.php" class="nav-item active">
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
        <div class="topbar-title"><i class="fas fa-chart-line" style="color:#0d5407;margin-right:8px;font-size:0.9rem;"></i> Progress Overview</div>
        <div class="topbar-date"><i class="far fa-calendar-alt" style="margin-right:5px;"></i><?php echo date('F j, Y'); ?></div>
    </div>

    <div class="main-content">
        <div class="page-banner">
            <div>
                <div class="banner-title">Progress Overview</div>
                <div class="banner-sub">Monitor student progress across all <?php echo count($lessons); ?> lessons</div>
            </div>
            <div class="banner-icon"><i class="fas fa-chart-bar"></i></div>
        </div>

        <!-- LESSON CARDS -->
        <div class="section-head">
            <div class="section-head-line"></div>
            <span class="section-head-text"><i class="fas fa-book-open" style="margin-right:8px;"></i>All Lessons</span>
            <div class="section-head-line"></div>
        </div>

        <div class="cards-grid">
        <?php foreach ($lessons as $idx => $lesson):
            $lid   = $lesson['lesson_id'];
            $lkey  = strtolower($lesson['lesson_name']);
            $cc    = $color_classes[$idx % 8];
            $cfg   = $lesson_config[$lkey] ?? ['icon'=>'fa-book','tag'=>ucfirst($lkey),'desc'=>'Lesson content.','cc'=>$cc];
            $dname = $display_names[$lkey] ?? ucfirst($lesson['lesson_name']);
            $stats = $lesson_stats[$lid];
        ?>
            <div class="lesson-card <?php echo $cc; ?>"
                 onclick="openModal(<?php echo $lid; ?>, '<?php echo addslashes($dname); ?>', '<?php echo $cfg['icon']; ?>', '<?php echo $cc; ?>')">
                <div class="card-strip"></div>
                <div class="card-icon-area">
                    <div class="card-icon-box"><i class="fas <?php echo $cfg['icon']; ?>"></i></div>
                    <div class="card-text">
                        <div class="card-title"><?php echo htmlspecialchars($dname); ?></div>
                        <div class="card-desc"><?php echo htmlspecialchars($cfg['desc']); ?></div>
                    </div>
                </div>
                <div class="card-footer-strip">
                    <div class="card-tag-row">
                        <span class="card-tag"><?php echo htmlspecialchars($cfg['tag']); ?></span>
                        <button class="card-arrow"
                            onclick="event.stopPropagation();openModal(<?php echo $lid; ?>, '<?php echo addslashes($dname); ?>', '<?php echo $cfg['icon']; ?>', '<?php echo $cc; ?>')">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                    <div class="card-prog-bar">
                        <div class="card-prog-fill" style="width:<?php echo $stats['pct']; ?>%"></div>
                    </div>
                    <div class="card-prog-stats">
                        <div class="prog-stat">
                            <div class="prog-stat-num"><?php echo $stats['done']; ?></div>
                            <div class="prog-stat-label">Done</div>
                        </div>
                        <div class="prog-stat">
                            <div class="prog-stat-num"><?php echo $stats['inp']; ?></div>
                            <div class="prog-stat-label">In Progress</div>
                        </div>
                        <div class="prog-stat">
                            <div class="prog-stat-num"><?php echo $stats['ns']; ?></div>
                            <div class="prog-stat-label">Not Started</div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>

        <!-- TOP PERFORMERS -->
        <div class="section-head">
            <div class="section-head-line"></div>
            <span class="section-head-text"><i class="fas fa-trophy" style="margin-right:8px;color:#f59e0b;"></i>Top Performers</span>
            <div class="section-head-line"></div>
        </div>
        <div class="table-card" style="margin-bottom:40px;">
            <div class="table-card-head">
                <div class="table-card-title">Top Performing Students</div>
                <div class="table-card-sub">Ranked by average score across all activities and final exams</div>
            </div>
            <?php if (empty($top_students)): ?>
            <div class="empty-state"><i class="fas fa-trophy"></i><p>No data yet.</p></div>
            <?php else: ?>
            <div class="table-scroll-hint"><i class="fas fa-arrows-left-right"></i> Swipe to see more</div>
            <div class="table-scroll-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Student</th>
                        <th>Section</th>
                        <th>Overall Avg</th>
                        <th>Lessons Done</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $rank_colors = ['#f59e0b','#94a3b8','#cd7c2f'];
                foreach ($top_students as $i => $s):
                    $bg      = $rank_colors[$i] ?? '#e0e0e0';
                    $sec_lbl = $s['section_id']==1 ? 'Section 1' : ($s['section_id']==2 ? 'Section 2' : 'N/A');
                    $sec_cls = $s['section_id']==1 ? 'sec-1'     : ($s['section_id']==2 ? 'sec-2'     : 'sec-0');
                ?>
                <tr>
                    <td><div class="rank-badge" style="background:<?php echo $bg; ?>"><?php echo $i+1; ?></div></td>
                    <td><strong><?php echo htmlspecialchars($s['student_fname'].' '.$s['student_lname']); ?></strong></td>
                    <td><span class="section-badge <?php echo $sec_cls; ?>"><?php echo $sec_lbl; ?></span></td>
                    <td>
                        <div class="progress-sm">
                            <div class="progress-sm-bar"><div class="progress-sm-fill" style="width:<?php echo min(100,$s['avg_score']); ?>%"></div></div>
                            <span class="progress-sm-pct"><?php echo $s['avg_score']; ?>%</span>
                        </div>
                    </td>
                    <td><strong><?php echo $s['lessons_done']; ?> / <?php echo count($lessons); ?></strong></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- MODAL -->
<div class="modal-overlay" id="modalOverlay" onclick="closeModalOutside(event)">
    <div class="modal-box">
        <div class="modal-header">
            <div class="modal-header-icon" id="modalIcon"></div>
            <div>
                <div class="modal-header-title" id="modalTitle">Lesson</div>
                <div class="modal-header-sub">Student Progress Details</div>
            </div>
            <button class="modal-close" onclick="closeModal()"><i class="fas fa-times"></i></button>
        </div>
        <div class="modal-filters">
            <select class="filter-select" id="sectionFilter" onchange="applyFilters()">
                <option value="all">All Sections</option>
                <option value="1">Section 1</option>
                <option value="2">Section 2</option>
            </select>
            <select class="filter-select" id="statusFilter" onchange="applyFilters()">
                <option value="all">All Status</option>
                <option value="done">Done</option>
                <option value="in_progress">In Progress</option>
                <option value="not_started">Not Started</option>
            </select>
            <div class="filter-date-wrap">
                <i class="fas fa-calendar-alt" style="color:#bbb;font-size:0.75rem;"></i>
                <span class="date-label">From</span>
                <input type="date" id="dateFrom" onchange="applyFilters()">
            </div>
            <div class="filter-date-wrap">
                <i class="fas fa-calendar-alt" style="color:#bbb;font-size:0.75rem;"></i>
                <span class="date-label">To</span>
                <input type="date" id="dateTo" onchange="applyFilters()">
            </div>
            <div class="filter-spacer"></div>
            <button class="btn-refresh" onclick="resetFilters()">
                <i class="fas fa-rotate-left"></i> Reset
            </button>
        </div>
        <div class="modal-body">
            <div class="modal-table-wrap">
            <table class="modal-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th>Section</th>
                        <th>Status</th>
                        <th>Exam Score</th>
                        <th>Last Activity</th>
                        <th>Date Completed</th>
                    </tr>
                </thead>
                <tbody id="modalTableBody"></tbody>
            </table>
            </div>
            <div class="modal-empty" id="modalEmpty" style="display:none;">
                <i class="fas fa-search"></i>No students found.
            </div>
        </div>
    </div>
</div>

<button class="mobile-toggle" id="mobileToggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>

<script>
const allLessonStudents = <?php
    $js_data = [];
    foreach ($lessons as $lesson) {
        $js_data[$lesson['lesson_id']] = $lesson_students[$lesson['lesson_id']] ?? [];
    }
    echo json_encode($js_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>;

const accentMap = {c1:'#f06595',c2:'#339af0',c3:'#e8a000',c4:'#40c057',c5:'#7950f2',c6:'#ff6b2b',c7:'#0db9c4',c8:'#e03131'};
const bgMap     = {c1:'#fff0f6',c2:'#e7f5ff',c3:'#fff9db',c4:'#ebfbee',c5:'#f3f0ff',c6:'#fff4e6',c7:'#e3fafc',c8:'#fff5f5'};

let currentLid = null, currentFilter = 'all', currentSectionFilter = 'all', currentStatusFilter = 'all', currentDateFrom = '', currentDateTo = '';

function openModal(lid, name, icon, cc) {
    currentLid = lid;
    currentFilter = 'all';
    currentSectionFilter = 'all';
    currentStatusFilter = 'all';
    currentDateFrom = '';
    currentDateTo = '';
    document.getElementById('sectionFilter').value = 'all';
    document.getElementById('statusFilter').value = 'all';
    document.getElementById('dateFrom').value = '';
    document.getElementById('dateTo').value = '';
    const accent = accentMap[cc] || '#0d5407';
    const bg     = bgMap[cc]     || '#f0f0f0';

    document.getElementById('modalTitle').textContent = name;
    const iconEl = document.getElementById('modalIcon');
    iconEl.innerHTML = `<i class="fas ${icon}"></i>`;
    iconEl.style.background = bg;
    iconEl.style.color = accent;
    document.querySelector('.modal-box').style.setProperty('--modal-accent', accent);

    renderTable();
    document.getElementById('modalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function renderTable() {
    const students = allLessonStudents[currentLid] || [];
    const tbody = document.getElementById('modalTableBody');
    const empty = document.getElementById('modalEmpty');
    tbody.innerHTML = '';

    let filtered = students;
    if (currentSectionFilter !== 'all') filtered = filtered.filter(s => s.section_id == currentSectionFilter);
    if (currentStatusFilter  !== 'all') filtered = filtered.filter(s => s.status === currentStatusFilter);
    if (currentDateFrom) {
        const from = new Date(currentDateFrom);
        from.setHours(0,0,0,0);
        filtered = filtered.filter(s => s.last_answered && new Date(s.last_answered) >= from);
    }
    if (currentDateTo) {
        const to = new Date(currentDateTo);
        to.setHours(23,59,59,999);
        filtered = filtered.filter(s => s.last_answered && new Date(s.last_answered) <= to);
    }

    if (!filtered.length) { empty.style.display = 'block'; return; }
    empty.style.display = 'none';

    filtered.forEach((s, i) => {
        const secLbl = s.section_id == 1 ? 'Section 1' : s.section_id == 2 ? 'Section 2' : 'N/A';
        const secCls = s.section_id == 1 ? 'sec-1'     : s.section_id == 2 ? 'sec-2'     : 'sec-0';

        let badge = '';
        if      (s.status === 'done')        badge = `<span class="status-badge status-done"><i class="fas fa-check-circle"></i> Done</span>`;
        else if (s.status === 'in_progress') badge = `<span class="status-badge status-inp"><i class="fas fa-spinner"></i> In Progress</span>`;
        else                                 badge = `<span class="status-badge status-ns"><i class="fas fa-minus"></i> Not Started</span>`;

        const score = s.status === 'done' && s.best_score !== null ? s.best_score + '/40' :
                      s.status === 'in_progress' ? '—' :
                      '—';
        const lastAct   = s.last_answered ? fmtDate(s.last_answered) : '—';
        const completed = s.status === 'done' && s.last_answered ? fmtDate(s.last_answered) : '—';

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td style="color:#bbb;font-size:0.78rem;">${i+1}</td>
            <td><strong>${esc(s.student_fname + ' ' + s.student_lname)}</strong></td>
            <td><span class="section-badge ${secCls}">${secLbl}</span></td>
            <td>${badge}</td>
            <td><strong>${score}</strong></td>
            <td style="color:#aaa;font-size:0.78rem;">${lastAct}</td>
            <td style="color:#aaa;font-size:0.78rem;">${completed}</td>`;
        tbody.appendChild(tr);
    });
}

function applyFilters() {
    currentSectionFilter = document.getElementById('sectionFilter').value;
    currentStatusFilter  = document.getElementById('statusFilter').value;
    currentDateFrom      = document.getElementById('dateFrom').value;
    currentDateTo        = document.getElementById('dateTo').value;
    renderTable();
}

function resetFilters() {
    currentSectionFilter = 'all';
    currentStatusFilter  = 'all';
    currentDateFrom      = '';
    currentDateTo        = '';
    document.getElementById('sectionFilter').value = 'all';
    document.getElementById('statusFilter').value  = 'all';
    document.getElementById('dateFrom').value       = '';
    document.getElementById('dateTo').value         = '';
    renderTable();
}

function closeModal() {
    document.getElementById('modalOverlay').classList.remove('active');
    document.body.style.overflow = '';
}

function closeModalOutside(e) {
    if (e.target === document.getElementById('modalOverlay')) closeModal();
}

function fmtDate(dt) {
    if (!dt) return '—';
    const d = new Date(dt);
    return d.toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'})
         + ' ' + d.toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit'});
}

function esc(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const isOpen = sidebar.classList.toggle('open');
    backdrop.style.display = isOpen ? 'block' : 'none';
}
document.addEventListener('click', function(e) {
    const sb = document.getElementById('sidebar'), t = document.getElementById('mobileToggle');
    if (window.innerWidth <= 768 && !sb.contains(e.target) && !t.contains(e.target)) {
        sb.classList.remove('open');
        document.getElementById('sidebarBackdrop').style.display = 'none';
    }
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeModal(); });
</script>
</body>
</html>