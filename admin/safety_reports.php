<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/SafetyReport.php';

$auth = new Auth();
if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$reports = [];
$roomsByReport = [];
$loadError = '';

try {
    $safetyReports = new SafetyReport();
    $reports = $safetyReports->getAllReports();
    foreach ($reports as $report) {
        if ((int) $report['wants_room_change'] === 1
            && (int) $report['transferred_to_room_id'] === 0
            && $report['status'] !== 'resolved') {
            $roomsByReport[(int) $report['report_id']] =
                $safetyReports->getAvailableRooms((int) $report['booking_id']);
        }
    }
} catch (Throwable $e) {
    error_log('Unable to load administrator safety reports: ' . $e->getMessage());
    $loadError = 'Safety reports could not be loaded. Check the database setup and refresh this page.';
}

$adminName = $auth->getUser()['full_name'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guest Safety Reports | StayScape Admin</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f8f7f3; color: #252820; font: 14px Arial, sans-serif; }
        a { color: inherit; text-decoration: none; }
        .sidebar { position: fixed; inset: 0 auto 0 0; display: flex; width: 250px; flex-direction: column; padding: 28px 20px; border-right: 1px solid #eae8e1; background: #fff; }
        .logo { margin: 0 10px 42px; font: 700 27px Georgia, serif; }
        .logo span { color: #b69a69; }
        .label { margin: 0 12px 14px; color: #85867e; font-size: 10px; font-weight: 700; letter-spacing: 2px; }
        .nav a { display: block; margin-bottom: 7px; padding: 13px 14px; border-radius: 7px; color: #73746d; font-size: 13px; }
        .nav a:hover, .nav .active { background: #eeece4; color: #252820; font-weight: 700; }
        .sidebar-bottom { margin-top: auto; padding: 15px 10px 0; border-top: 1px solid #eae8e1; }
        .sidebar-bottom strong, .sidebar-bottom small { display: block; margin-bottom: 7px; }
        .sidebar-bottom small { color: #85867e; }
        .sidebar-bottom a { color: #9b6259; font-size: 12px; }
        main { max-width: 1200px; margin-left: 250px; padding: 38px 4%; }
        .topbar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 30px; }
        .topbar small { color: #85867e; font-size: 11px; }
        h1 { margin: 8px 0 0; font: 500 32px Georgia, serif; }
        .intro, .notice, .report { border: 1px solid #eae8e1; border-radius: 11px; background: #fff; }
        .intro { margin-bottom: 20px; padding: 20px 22px; color: #66675f; line-height: 1.65; }
        .notice { margin-bottom: 18px; padding: 13px 16px; background: #f7eee2; color: #69512f; }
        .report { margin-bottom: 16px; padding: 22px; }
        .report-head { display: flex; justify-content: space-between; gap: 20px; }
        .report-head h2 { margin: 8px 0; font: 500 21px Georgia, serif; }
        .badge { display: inline-block; padding: 6px 10px; border-radius: 20px; background: #eeece4; color: #695b3f; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        .meta { color: #77786f; font-size: 12px; line-height: 1.65; }
        .description { padding: 14px 0; line-height: 1.65; white-space: pre-wrap; overflow-wrap: anywhere; }
        .action { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; padding-top: 14px; border-top: 1px solid #eae8e1; }
        .action label { display: block; margin-bottom: 7px; font-size: 12px; font-weight: 700; }
        .action input, .action select, .action textarea { width: 100%; padding: 10px; border: 1px solid #deded7; border-radius: 7px; font: inherit; }
        .action textarea { min-height: 82px; resize: vertical; }
        .full { grid-column: 1 / -1; }
        button { padding: 12px 18px; border: 0; border-radius: 7px; background: #252820; color: #fff; font-weight: 700; cursor: pointer; }
        button:hover { background: #45483e; }
        button:disabled { opacity: .5; cursor: not-allowed; }
        .empty { padding: 45px; border: 1px solid #eae8e1; border-radius: 11px; background: #fff; text-align: center; color: #77786f; }
        @media (max-width: 760px) { .sidebar { position: static; width: 100%; height: auto; } .logo { margin-bottom: 20px; } .nav { display: flex; flex-wrap: wrap; } .nav a { margin-right: 5px; } .sidebar-bottom { margin-top: 15px; } main { margin-left: 0; padding: 25px 16px; } .action { grid-template-columns: 1fr; } .full { grid-column: auto; } .report-head { display: block; } }
    </style>
</head>
<body>
    <aside class="sidebar">
        <a class="logo" href="dashboard.php">Stay<span>Scape.</span></a>
        <div class="label">ADMINISTRATION</div>
        <nav class="nav">
            <a href="dashboard.php">Overview</a>
            <a class="active" href="safety_reports.php">Guest safety reports</a>
        </nav>
        <div class="sidebar-bottom">
            <strong><?= e($adminName) ?></strong>
            <small>Administrator</small>
            <a href="../logout.php">Sign out</a>
        </div>
    </aside>
    <main>
        <header class="topbar">
            <div><small>ADMINISTRATION / GUEST SUPPORT</small><h1>Safety reports</h1></div>
        </header>
        <div class="intro">Private reports linked to a confirmed upcoming or current stay. Review the report, update its status, and provide a response. If the guest asked to move rooms, an eligible vacant room at the same property can be assigned here.</div>
        <?php if (isset($_SESSION['admin_report_message'])): ?>
            <div class="notice" role="status"><?= e($_SESSION['admin_report_message']) ?></div>
            <?php unset($_SESSION['admin_report_message']); ?>
        <?php endif; ?>
        <?php if ($loadError !== ''): ?>
            <div class="notice" role="alert"><?= e($loadError) ?></div>
        <?php elseif (count($reports) === 0): ?>
            <div class="empty">There are no guest safety reports yet.</div>
        <?php else: ?>
            <?php foreach ($reports as $report): ?>
                <?php
                    $reportId = (int) $report['report_id'];
                    $availableRooms = $roomsByReport[$reportId] ?? [];
                    $transferAlreadyDone = (int) $report['transferred_to_room_id'] > 0;
                ?>
                <article class="report">
                    <div class="report-head">
                        <div>
                            <span class="badge"><?= e(['pending' => 'New', 'reviewed' => 'In review', 'resolved' => 'Resolved'][$report['status']] ?? $report['status']) ?></span>
                            <h2><?= e(ucwords(str_replace('_', ' ', $report['category']))) ?> · <?= e($report['property_name']) ?></h2>
                            <div class="meta">Report #<?= $reportId ?> · <?= e(date('M j, Y g:i A', strtotime($report['created_at']))) ?><br>
                                Guest: <?= e($report['guest_name']) ?> (<?= e($report['guest_email']) ?>) · Booking <?= e($report['booking_reference']) ?><br>
                                Reported room: <?= e($report['reported_room']) ?> · Current room: <?= e($report['current_room']) ?><br>
                                Stay: <?= e(date('M j, Y', strtotime($report['check_in']))) ?> – <?= e(date('M j, Y', strtotime($report['check_out']))) ?>
                            </div>
                        </div>
                        <?php if ((int) $report['wants_room_change'] === 1): ?>
                            <span class="badge">Room change requested</span>
                        <?php endif; ?>
                    </div>
                    <div class="description"><?= e($report['description']) ?></div>
                    <?php if ($transferAlreadyDone): ?>
                        <p class="meta">Room transfer completed. Current room: <?= e($report['current_room']) ?></p>
                    <?php endif; ?>
                    <form class="action" method="post" action="handle_safety_report.php">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="report_id" value="<?= $reportId ?>">
                        <div>
                            <label for="status-<?= $reportId ?>">Report status</label>
                            <select id="status-<?= $reportId ?>" name="status" required>
                                <?php foreach (['pending' => 'New', 'reviewed' => 'In review', 'resolved' => 'Resolved'] as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= $report['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ((int) $report['wants_room_change'] === 1 && !$transferAlreadyDone): ?>
                            <div>
                                <label for="room-<?= $reportId ?>">Optional room transfer</label>
                                <select id="room-<?= $reportId ?>" name="target_room_id">
                                    <option value="0">No room transfer</option>
                                    <?php foreach ($availableRooms as $room): ?>
                                        <option value="<?= (int) $room['room_id'] ?>"><?= e($room['room_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (count($availableRooms) === 0): ?><p class="meta">No eligible vacant room is currently available for the full stay.</p><?php endif; ?>
                            </div>
                        <?php else: ?>
                            <input type="hidden" name="target_room_id" value="0">
                        <?php endif; ?>
                        <div class="full">
                            <label for="response-<?= $reportId ?>">Response to guest</label>
                            <textarea id="response-<?= $reportId ?>" name="admin_response" maxlength="2000" required><?= e($report['admin_response'] ?? '') ?></textarea>
                        </div>
                        <div class="full"><button type="submit">Save response and action</button></div>
                    </form>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
