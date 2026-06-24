<?php
session_start();
if (!isset($_SESSION['teacher_logged_in']) || !$_SESSION['teacher_logged_in']) {
    http_response_code(403);
    exit('Unauthorized');
}

$conn = new mysqli('localhost', 'root', '', 'kinder_db');
if ($conn->connect_error) {
    http_response_code(500);
    exit('Connection failed');
}

// ── Audit Log Filters ──
$filter_date   = trim($_GET['filter_date']   ?? '');
$filter_month  = trim($_GET['filter_month']  ?? '');
$filter_year   = trim($_GET['filter_year']   ?? '');
$filter_action = trim($_GET['filter_action'] ?? '');

// Build WHERE clause
$where_parts = [];
$bind_types  = '';
$bind_vals   = [];

if ($filter_date !== '') {
    $where_parts[] = "DATE(created_at) = ?";
    $bind_types   .= 's';
    $bind_vals[]   = $filter_date;
} elseif ($filter_month !== '') {
    $where_parts[] = "DATE_FORMAT(created_at, '%Y-%m') = ?";
    $bind_types   .= 's';
    $bind_vals[]   = $filter_month;
} elseif ($filter_year !== '') {
    $where_parts[] = "YEAR(created_at) = ?";
    $bind_types   .= 'i';
    $bind_vals[]   = (int)$filter_year;
}

if ($filter_action !== '') {
    $where_parts[] = "action = ?";
    $bind_types   .= 's';
    $bind_vals[]   = $filter_action;
}

$where_sql = count($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';

$sql = "SELECT log_id, teacher_id, teacher_fullname, action, action_detail, created_at
        FROM audit_logs_table
        $where_sql
        ORDER BY created_at DESC
        LIMIT 200";

$stmt = $conn->prepare($sql);
if ($bind_types && $bind_vals) {
    $stmt->bind_param($bind_types, ...$bind_vals);
}
$stmt->execute();
$logs_result = $stmt->get_result();
$logs = [];
while ($row = $logs_result->fetch_assoc()) {
    $logs[] = $row;
}
$stmt->close();
$conn->close();

$has_filter = $filter_date || $filter_month || $filter_year || $filter_action;

// Badge config
$badge_map = [
    'login'             => ['class' => 'badge-login',    'icon' => 'fa-right-to-bracket',  'label' => 'Login'],
    'logout'            => ['class' => 'badge-logout',   'icon' => 'fa-right-from-bracket', 'label' => 'Logout'],
    'truncate_students' => ['class' => 'badge-truncate', 'icon' => 'fa-trash-can',          'label' => 'Reset Students'],
];
?>
<!-- Log Count -->
<div class="log-count">Showing <span><?php echo count($logs); ?></span> record<?php echo count($logs) !== 1 ? 's' : ''; ?></div>

<!-- Log Table -->
<div class="log-table-wrap">
    <table class="log-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Teacher</th>
                <th>Action</th>
                <th>Detail</th>
                <th>Date & Time</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($logs)): ?>
            <tr>
                <td colspan="5">
                    <div class="log-empty">
                        <i class="fas fa-scroll"></i>
                        <p>No audit logs found<?php echo $has_filter ? ' for the selected filter.' : ' yet.'; ?></p>
                    </div>
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($logs as $log):
                $dt         = new DateTime($log['created_at']);
                $action_key = $log['action'];
                $badge      = $badge_map[$action_key] ?? ['class' => 'badge-logout', 'icon' => 'fa-circle', 'label' => ucfirst($action_key)];
            ?>
            <tr>
                <td class="log-id-cell">#<?php echo $log['log_id']; ?></td>
                <td>
                    <div style="font-weight:800;color:#1a1a2e;"><?php echo htmlspecialchars($log['teacher_fullname']); ?></div>
                    <div style="font-size:0.72rem;color:#bbb;font-weight:700;">ID: <?php echo $log['teacher_id']; ?></div>
                </td>
                <td>
                    <span class="action-badge <?php echo $badge['class']; ?>">
                        <i class="fas <?php echo $badge['icon']; ?>"></i>
                        <?php echo $badge['label']; ?>
                    </span>
                </td>
                <td class="log-detail" title="<?php echo htmlspecialchars($log['action_detail'] ?? ''); ?>">
                    <?php echo htmlspecialchars($log['action_detail'] ?? '—'); ?>
                </td>
                <td>
                    <div class="log-date"><?php echo $dt->format('M j, Y'); ?></div>
                    <div class="log-time"><?php echo $dt->format('g:i A'); ?></div>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>