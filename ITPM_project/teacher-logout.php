<?php
session_start();

// ── Audit log: logout (capture before session is destroyed) ──
if (!empty($_SESSION['teacher_logged_in'])) {
    $host   = 'localhost';
    $dbname = 'kinder_db';
    $dbuser = 'root';
    $dbpass = '';

    try {
        $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $log_stmt = $pdo->prepare("
            INSERT INTO audit_logs_table (teacher_id, teacher_fullname, action, action_detail)
            VALUES (:tid, :fname, 'logout', 'Teacher logged out')
        ");
        $log_stmt->execute([
            ':tid'   => $_SESSION['teacher_id']   ?? 0,
            ':fname' => $_SESSION['teacher_name'] ?? 'Unknown',
        ]);
    } catch (PDOException $e) {
        // Silently fail — don't block logout
    }
}

// Destroy lahat ng session data
session_unset();
session_destroy();

// I-redirect sa login page
header('Location: teacher-login.php');
exit;
?>