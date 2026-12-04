<<<<<<< HEAD

<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/StayImage.php';
require_once __DIR__ . '/../config/Database.php';

$auth = new Auth();

// Protect administrator dashboard
if (!$auth->isLoggedIn()) {
    header('Location: ../login.php');
    exit;
}

// Only administrators can access this page
if (!$auth->hasRole('admin')) {

    $user = $auth->getUser();

    if ($user['role'] === 'guest') {
        header('Location: ../guest/dashboard.php');
    } elseif ($user['role'] === 'owner') {
        header('Location: ../owner/dashboard.php');
    } else {
        header('Location: ../login.php');
    }

    exit;
}

$user = $auth->getUser();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
$propertyCategories = ['Standard Homestay', 'Beach/Pool Resort', 'Luxury Hotel'];
$propertySettingsNotice = $_SESSION['admin_property_settings_notice'] ?? null;
unset($_SESSION['admin_property_settings_notice']);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$users = [];
$properties = [];
$propertySettings = [];
$reservations = [];
$categories = [];
$stats = [
    'users' => 0,
    'properties' => 0,
    'reservations' => 0,
    'pending' => 0
];

try {
    $database = new Database();
    $connection = $database->connect();

    $userResult = $connection->query(
        "SELECT full_name, email, role, account_status
         FROM users
         WHERE role IN ('guest', 'owner')
         ORDER BY created_at DESC"
    );

    if ($userResult) {
        while ($row = $userResult->fetch_assoc()) {
            $users[] = [
                'name' => $row['full_name'],
                'email' => $row['email'],
                'role' => ucfirst($row['role']),
                'status' => ucfirst($row['account_status'])
            ];
        }
    }

    $propertyResult = $connection->query(
        "SELECT p.property_name, p.property_image, u.full_name AS owner_name,
                p.address AS location,
                p.property_status,
                (SELECT COUNT(*)
                 FROM bookings b
                 INNER JOIN rooms r ON r.room_id = b.room_id
                 WHERE r.property_id = p.property_id) AS reservation_count,
                p.property_type AS category_name
         FROM properties p
         INNER JOIN users u ON u.user_id = p.owner_id
         WHERE p.property_status = 'approved'
         ORDER BY p.created_at DESC"
    );

    if ($propertyResult) {
        while ($row = $propertyResult->fetch_assoc()) {
            $properties[] = [
                'name' => $row['property_name'],
                'image' => StayImage::forProperty(
                    $row['property_name'],
                    $row['property_image']
                ),
                'owner' => $row['owner_name'],
                'location' => $row['location'],
                'status' => ucfirst($row['property_status']),
                'reservations' => (int) $row['reservation_count'],
                'category' => $row['category_name']
            ];
        }
    }

    $propertySettingsResult = $connection->query(
        "SELECT property_id, property_name, address, city, province,
                property_type, property_status
         FROM properties
         ORDER BY property_name"
    );
    if ($propertySettingsResult) {
        while ($row = $propertySettingsResult->fetch_assoc()) {
            $propertySettings[] = [
                'id' => (int) $row['property_id'],
                'name' => $row['property_name'],
                'address' => $row['address'],
                'city' => $row['city'],
                'province' => $row['province'] ?? '',
                'type' => $row['property_type'],
                'status' => $row['property_status']
            ];
        }
    }

    $reservationResult = $connection->query(
        "SELECT g.full_name AS guest_name, b.booking_reference,
                p.property_name, r.room_name,
                b.check_in, b.check_out, DATEDIFF(b.check_out, b.check_in) AS nights,
                b.number_of_guests,
                b.total_price, b.booking_status, b.special_requests,
                pay.payment_method, pay.payment_reference, pay.payment_status,
                p.property_type AS category_name
         FROM bookings b
         INNER JOIN users g ON g.user_id = b.guest_id
         INNER JOIN rooms r ON r.room_id = b.room_id
         INNER JOIN properties p ON p.property_id = r.property_id
         LEFT JOIN payments pay ON pay.booking_id = b.booking_id
         ORDER BY b.created_at DESC"
    );

    if ($reservationResult) {
        while ($row = $reservationResult->fetch_assoc()) {
            $reservations[] = [
                'guest' => $row['guest_name'],
                'reference' => $row['booking_reference'],
                'property' => $row['property_name'],
                'room' => $row['room_name'],
                'guests' => (int) $row['number_of_guests'],
                'nights' => (int) $row['nights'],
                'date' => date('F j', strtotime($row['check_in']))
                    . '–' . date('F j, Y', strtotime($row['check_out'])),
                'amount' => (float) $row['total_price'],
                'status' => ucfirst($row['booking_status']),
                'payment_method' => $row['payment_method'] ? ucwords(str_replace('_', ' ', $row['payment_method'])) : 'Not recorded',
                'payment_reference' => $row['payment_reference'] ?: '—',
                'payment_status' => $row['payment_status'] ? ucfirst($row['payment_status']) : 'Not recorded',
                'special_requests' => $row['special_requests'] ?: '—',
                'category' => $row['category_name']
            ];
        }
    }

    $categoryResult = $connection->query(
        "SELECT
            p.property_type AS category_name,
            COUNT(DISTINCT p.property_id) AS category_count,
            COUNT(DISTINCT b.booking_id) AS reservation_count
         FROM properties p
         LEFT JOIN rooms r ON r.property_id = p.property_id
         LEFT JOIN bookings b ON b.room_id = r.room_id
         WHERE p.property_status = 'approved'
         GROUP BY p.property_type
         ORDER BY CASE p.property_type
             WHEN 'Standard Homestay' THEN 1
             WHEN 'Beach/Pool Resort' THEN 2
             WHEN 'Luxury Hotel' THEN 3
             ELSE 4
         END"
    );
    if ($categoryResult) {
        while ($row = $categoryResult->fetch_assoc()) {
            $categories[] = [
                'name' => $row['category_name'],
                'count' => (int) $row['category_count'],
                'reservations' => (int) $row['reservation_count']
            ];
        }
    }

    $statsQueries = [
        'users' => "SELECT COUNT(*) AS total FROM users WHERE role IN ('guest', 'owner')",
        'properties' => "SELECT COUNT(*) AS total FROM properties WHERE property_status = 'approved'",
        'reservations' => "SELECT COUNT(*) AS total FROM bookings",
        'pending' => "SELECT COUNT(*) AS total FROM bookings WHERE booking_status = 'pending'"
    ];

    foreach ($statsQueries as $key => $sql) {
        $result = $connection->query($sql);
        if ($result && $row = $result->fetch_assoc()) {
            $stats[$key] = (int) $row['total'];
        }
    }
} catch (RuntimeException $e) {
    error_log($e->getMessage());
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>StayScape | Administrator Dashboard</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --background: #f8f7f3;
    --white: #ffffff;
    --dark: #252820;
    --muted: #85867e;
    --gold: #b69a69;
    --border: #eae8e1;
    --cream: #eeece4;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--dark);
}

a {
    text-decoration: none;
    color: inherit;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: white;
    border-right: 1px solid var(--border);
    padding: 30px 20px;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 700;
    margin: 0 10px 45px;
    letter-spacing: -1px;
}

.logo span {
    color: var(--gold);
}

.sidebar-label {
    font-size: 10px;
    color: var(--muted);
    letter-spacing: 2px;
    font-weight: 700;
    margin: 0 12px 15px;
}

.sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-nav a {
    padding: 13px 14px;
    border-radius: 7px;
    font-size: 13px;
    color: #73746d;
    transition: .2s;
}

.sidebar-nav a:hover,
.sidebar-nav a.active {
    background: var(--cream);
    color: var(--dark);
}

.sidebar-nav a.active {
    font-weight: 700;
    border-left: 3px solid var(--gold);
}

.sidebar-nav a span {
    margin-right: 12px;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid var(--border);
    padding-top: 20px;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 10px;
}

.avatar {
    width: 39px;
    height: 39px;
    background: var(--cream);
    color: #756548;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-weight: 700;
}

.admin-profile strong {
    font-size: 12px;
    display: block;
}

.admin-profile small {
    color: var(--muted);
    font-size: 10px;
}

.logout {
    display: block;
    margin: 15px 10px 0;
    font-size: 12px;
    color: #9b6259;
}

/* MAIN CONTENT */

.main {
    margin-left: 250px;
    padding: 35px 4%;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 35px;
}

.topbar small {
    color: var(--muted);
    font-size: 11px;
}

.topbar h2 {
    font-family: 'Playfair Display', serif;
    font-size: 28px;
    font-weight: 500;
    margin-top: 5px;
}

.admin-label {
    background: var(--cream);
    color: #786849;
    padding: 10px 14px;
    border-radius: 6px;
    font-size: 11px;
}

/* WELCOME */

.welcome {
    background:
        linear-gradient(90deg, rgba(25, 28, 25, .78), rgba(25, 28, 25, .2)),
        url('../img/hotelbc.jpg') center/cover;
    color: white;
    padding: 43px;
    border-radius: 12px;
    margin-bottom: 30px;
}

.welcome-label {
    color: #d8c5a0;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 12px;
}

.welcome h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    font-weight: 500;
    margin-bottom: 10px;
}

.welcome p {
    color: #e5e4df;
    font-size: 12px;
    line-height: 1.7;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 45px;
}

.stat-card {
    background: white;
    padding: 23px;
    border: 1px solid var(--border);
    border-radius: 9px;
}

.stat-icon {
    font-size: 20px;
    margin-bottom: 15px;
}

.stat-card small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.stat-card h3 {
    font-size: 27px;
    font-weight: 600;
}

.stat-note {
    color: var(--gold);
    font-size: 10px;
    margin-top: 7px;
}

/* SECTIONS */

.section {
    margin-bottom: 48px;
    scroll-margin-top: 25px;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.section-label {
    color: var(--gold);
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 8px;
}

.section-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 500;
}

/* TABLES */

.table-container {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    overflow-x: auto;
}

.admin-notice {
    margin-bottom: 16px;
    padding: 12px 15px;
    border-radius: 7px;
    font-size: 12px;
}

.admin-notice.success {
    background: #e8f3e9;
    color: #467c50;
}

.admin-notice.error {
    background: #f8e9e6;
    color: #a45c50;
}

.property-settings-table {
    min-width: 1180px;
}

.property-settings-table input,
.property-settings-table select {
    width: 100%;
    min-width: 105px;
    padding: 9px 10px;
    border: 1px solid var(--border);
    border-radius: 5px;
    background: white;
    color: var(--dark);
    font: inherit;
    font-size: 11px;
}

.property-settings-table .address-input {
    min-width: 310px;
}

.property-settings-table .property-name-cell {
    min-width: 190px;
}

.property-settings-table button {
    padding: 10px 13px;
    border: 0;
    border-radius: 5px;
    background: var(--dark);
    color: white;
    cursor: pointer;
    font: inherit;
    font-size: 11px;
    font-weight: 600;
}

.property-settings-table button:hover {
    background: var(--gold);
}

.property-thumb {
    display: block;
    width: 76px;
    height: 48px;
    border-radius: 5px;
    background: linear-gradient(135deg, #d6c6a9, #716b57);
    object-fit: cover;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    text-align: left;
    background: #f5f4ef;
    padding: 16px;
    color: var(--muted);
    font-size: 10px;
    letter-spacing: 1px;
    font-weight: 700;
}

td {
    padding: 17px 16px;
    border-top: 1px solid var(--border);
    font-size: 11px;
}

td strong {
    font-weight: 600;
}

/* BADGES */

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 5px;
    font-size: 10px;
}

.badge.active,
.badge.approved,
.badge.confirmed {
    background: #e8f3e9;
    color: #467c50;
}

.badge.pending {
    background: #f8f0df;
    color: #98743b;
}

.badge.cancelled {
    background: #f8e9e6;
    color: #a45c50;
}

/* REPORT CARDS */

.report-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.report-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 25px;
}

.report-card h3 {
    font-family: 'Playfair Display', serif;
    font-size: 20px;
    margin-bottom: 10px;
}

.report-card p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

/* PLACEHOLDER */

.placeholder {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 30px;
}

.placeholder p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

/* FOOTER */

footer {
    border-top: 1px solid var(--border);
    padding: 22px 0;
    color: var(--muted);
    font-size: 10px;
}

/* RESPONSIVE */

@media(max-width: 1150px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 850px) {
    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
    }
}

@media(max-width: 600px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 18px;
    }

    .logo {
        margin-bottom: 20px;
    }

    .sidebar-nav {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }

    .sidebar-bottom {
        display: none;
    }

    .main {
        margin-left: 0;
        padding: 22px 5%;
    }

    .stats-grid,
    .report-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .welcome {
        padding: 28px 22px;
    }

    .welcome h1 {
        font-size: 27px;
    }

    .topbar h2 {
        font-size: 23px;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <a href="dashboard.php" class="logo">
        Stay<span>Scape.</span>
    </a>

    <div class="sidebar-label">ADMINISTRATION</div>

    <nav class="sidebar-nav">

        <a href="#overview" class="active">
            <span>⌂</span> Overview
        </a>

        <a href="#users">
            <span>♙</span> User Management
        </a>

        <a href="#properties">
            <span>⌂</span> Properties
        </a>

        <a href="#property-settings">
            <span>⚙</span> Property Settings
        </a>

        <a href="#reservations">
            <span>▤</span> Reservations
        </a>

        <a href="#categories">
            <span>▦</span> Categories
        </a>

        <a href="#reports">
            <span>▥</span> Reports
        </a>

        <a href="safety_reports.php">
            <span>♡</span> Guest Safety Reports
        </a>

        <a href="#settings">
            <span>⚙</span> Settings
        </a>

    </nav>

    <div class="sidebar-bottom">

        <div class="admin-profile">

            <div class="avatar">
                <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
            </div>

            <div>
                <strong><?= e($user['full_name']) ?></strong>
                <small>Administrator</small>
            </div>

        </div>

        <a href="../logout.php" class="logout">
            ↗ Sign Out
        </a>

    </div>

</aside>


<!-- MAIN CONTENT -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar" id="overview">

        <div>

            <small>ADMINISTRATION / OVERVIEW</small>

            <h2>System Overview</h2>

        </div>

        <div class="admin-label">
            ADMINISTRATOR
        </div>

    </header>


    <!-- WELCOME -->

    <section class="welcome">

        <div class="welcome-label">
            STAYSCAPE MANAGEMENT PORTAL
        </div>

        <h1>
            Welcome back,<br>
            <?= e($user['full_name']) ?>.
        </h1>

        <p>
            Monitor platform activities, manage users,
            review property listings, and oversee reservations.
        </p>

    </section>


    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon">♙</div>

            <small>Total Users</small>

            <h3><?= str_pad((string) $stats['users'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Registered accounts</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">⌂</div>

            <small>Total Properties</small>

            <h3><?= str_pad((string) $stats['properties'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Approved properties</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">▤</div>

            <small>Total Reservations</small>

            <h3><?= str_pad((string) $stats['reservations'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Confirmed reservations</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">◷</div>

            <small>Pending Approvals</small>

            <h3><?= str_pad((string) $stats['pending'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Booking approvals</div>

        </div>

    </section>


    <!-- USER MANAGEMENT -->

    <section class="section" id="users">

        <div class="section-header">

            <div>

                <div class="section-label">
                    PLATFORM ACCOUNTS
                </div>

                <h2>User Management</h2>

            </div>

        </div>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>FULL NAME</th>
                        <th>EMAIL ADDRESS</th>
                        <th>ACCOUNT ROLE</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($users as $account): ?>

                        <tr>

                            <td>
                                <strong><?= e($account['name']) ?></strong>
                            </td>

                            <td><?= e($account['email']) ?></td>

                            <td><?= e($account['role']) ?></td>

                            <td>
                                <span class="badge <?= strtolower($account['status']) ?>">
                                    <?= e($account['status']) ?>
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- PROPERTY MANAGEMENT -->

    <section class="section" id="properties">

        <div class="section-header">

            <div>

                <div class="section-label">
                    PROPERTY VERIFICATION
                </div>

                <h2>Property Management</h2>

            </div>

        </div>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>PHOTO</th>
                        <th>PROPERTY NAME</th>
                        <th>PROPERTY OWNER</th>
                        <th>LOCATION</th>
                        <th>CATEGORY</th>
                        <th>RESERVATIONS</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($properties as $property): ?>

                        <tr>

                            <td>
                                <?php if ($property['image'] !== ''): ?>
                                    <img class="property-thumb" src="../<?= e($property['image']) ?>" alt="<?= e($property['name']) ?>" loading="lazy">
                                <?php endif; ?>
                            </td>

                            <td>
                                <strong><?= e($property['name']) ?></strong>
                            </td>

                            <td><?= e($property['owner']) ?></td>

                            <td><?= e($property['location']) ?></td>

                            <td><?= e($property['category']) ?></td>

                            <td><?= (int) $property['reservations'] ?></td>

                            <td>

                                <span class="badge <?= strtolower($property['status']) ?>">
                                    <?= e($property['status']) ?>
                                </span>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <div class="section-header" id="property-settings" style="margin-top: 35px;">
            <div>
                <div class="section-label">ADMIN CONTROLS</div>
                <h2>Property Location &amp; Category Settings</h2>
            </div>
        </div>

        <p style="margin: -10px 0 18px; color: var(--muted); font-size: 12px;">
            Edit the displayed address and classification for each property.
        </p>

        <?php if (is_array($propertySettingsNotice) && !empty($propertySettingsNotice['message'])): ?>
            <div class="admin-notice <?= ($propertySettingsNotice['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="status">
                <?= e($propertySettingsNotice['message']) ?>
            </div>
        <?php endif; ?>

        <div class="table-container">
            <table class="property-settings-table">
                <thead>
                    <tr>
                        <th>PROPERTY</th>
                        <th>FULL ADDRESS</th>
                        <th>CITY / MUNICIPALITY</th>
                        <th>PROVINCE</th>
                        <th>ACCOMMODATION CATEGORY</th>
                        <th>ACTION</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($propertySettings as $propertySetting): ?>
                        <?php $settingsFormId = 'property-settings-' . (int) $propertySetting['id']; ?>
                        <tr>
                            <td class="property-name-cell">
                                <form id="<?= e($settingsFormId) ?>" method="post" action="save_property_settings.php">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="property_id" value="<?= (int) $propertySetting['id'] ?>">
                                </form>
                                <strong><?= e($propertySetting['name']) ?></strong>
                                <br><small><?= e(ucfirst($propertySetting['status'])) ?></small>
                            </td>
                            <td>
                                <input class="address-input" form="<?= e($settingsFormId) ?>" type="text" name="address" maxlength="255" value="<?= e($propertySetting['address']) ?>" required>
                            </td>
                            <td>
                                <input form="<?= e($settingsFormId) ?>" type="text" name="city" maxlength="100" value="<?= e($propertySetting['city']) ?>" required>
                            </td>
                            <td>
                                <input form="<?= e($settingsFormId) ?>" type="text" name="province" maxlength="100" value="<?= e($propertySetting['province']) ?>">
                            </td>
                            <td>
                                <select form="<?= e($settingsFormId) ?>" name="property_type" required>
                                    <?php foreach ($propertyCategories as $propertyCategory): ?>
                                        <option value="<?= e($propertyCategory) ?>" <?= $propertySetting['type'] === $propertyCategory ? 'selected' : '' ?>>
                                            <?= e($propertyCategory) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <button form="<?= e($settingsFormId) ?>" type="submit">Save Changes</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </section>


    <!-- RESERVATIONS -->

    <section class="section" id="reservations">

        <div class="section-header">

            <div>

                <div class="section-label">
                    PLATFORM BOOKING ACTIVITY
                </div>

                <h2>All Reservations</h2>

            </div>

        </div>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>GUEST</th>
                        <th>PROPERTY / ROOM</th>
                        <th>CATEGORY</th>
                        <th>DATES</th>
                        <th>GUESTS</th>
                        <th>PAYMENT</th>
                        <th>REQUESTS</th>
                        <th>AMOUNT</th>
                        <th>STATUS</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($reservations as $reservation): ?>

                        <tr>

                            <td><strong><?= e($reservation['guest']) ?></strong><br><small><?= e($reservation['reference']) ?></small></td>

                            <td><?= e($reservation['property']) ?><br><small><?= e($reservation['room']) ?></small></td>

                            <td><?= e($reservation['category']) ?></td>

                            <td><?= e($reservation['date']) ?><br><small><?= (int) $reservation['nights'] ?> <?= (int) $reservation['nights'] === 1 ? 'night' : 'nights' ?></small></td>

                            <td><?= (int) $reservation['guests'] ?></td>

                            <td><?= e($reservation['payment_method']) ?><br><small><?= e($reservation['payment_status']) ?><?= $reservation['payment_reference'] !== '—' ? ' · ' . e($reservation['payment_reference']) : '' ?></small></td>

                            <td><?= e($reservation['special_requests']) ?></td>

                            <td>₱<?= number_format($reservation['amount']) ?></td>

                            <td>

                                <span class="badge <?= strtolower($reservation['status']) ?>">
                                    <?= e($reservation['status']) ?>
                                </span>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- CATEGORIES -->

    <section class="section" id="categories">

        <div class="section-header">

            <div>

                <div class="section-label">
                    SYSTEM CLASSIFICATION
                </div>

                <h2>Accommodation Categories</h2>

            </div>

        </div>

        <?php if (count($categories) === 0): ?>
            <div class="placeholder"><p>No approved accommodation categories yet.</p></div>
        <?php else: ?>
            <div class="report-grid">
                <?php foreach ($categories as $category): ?>
                    <div class="report-card">
                        <h3><?= e($category['name']) ?></h3>
                        <p><?= (int) $category['count'] ?> approved <?= (int) $category['count'] === 1 ? 'property' : 'properties' ?> · <?= (int) $category['reservations'] ?> <?= (int) $category['reservations'] === 1 ? 'reservation' : 'reservations' ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>


    <!-- REPORTS -->

    <section class="section" id="reports">

        <div class="section-header">

            <div>

                <div class="section-label">
                    SYSTEM PERFORMANCE
                </div>

                <h2>Reports and Analytics</h2>

            </div>

        </div>

        <div class="report-grid">

            <div class="report-card">

                <h3>User Reports</h3>

                <p>
                    View guest registrations, property owner
                    registrations, and account activity.
                </p>

            </div>

            <div class="report-card">

                <h3>Booking Reports</h3>

                <p>
                    Monitor reservations, cancellations,
                    booking statuses, and accommodation activity.
                </p>

            </div>

            <div class="report-card">

                <h3>Property Reports</h3>

                <p>
                    Review property listings, approvals,
                    and accommodation categories.
                </p>

            </div>

            <div class="report-card">

                <h3>Financial Reports</h3>

                <p>
                    Monitor payment transactions and
                    platform financial summaries.
                </p>

            </div>

        </div>

    </section>


    <!-- SETTINGS -->

    <section class="section" id="settings">

        <div class="section-header">

            <div>

                <div class="section-label">
                    ADMINISTRATOR ACCOUNT
                </div>

                <h2>Account Settings</h2>

            </div>

        </div>

        <div class="placeholder">

            <p>
                Administrator Name: <?= e($user['full_name']) ?><br>
                Email Address: <?= e($user['email']) ?><br>
                Account Type: Administrator
            </p>

            <br>

            <a href="../logout.php" style="color:#b69a69;font-size:12px;">
                Sign Out →
            </a>

        </div>

    </section>


    <!-- FOOTER -->

    <footer>

        © <?= date('Y') ?> StayScape. All rights reserved.

    </footer>

</main>

</body>
</html>
=======

<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../config/Database.php';

$auth = new Auth();

// Protect administrator dashboard
if (!$auth->isLoggedIn()) {
    header('Location: ../login.php');
    exit;
}

// Only administrators can access this page
if (!$auth->hasRole('admin')) {

    $user = $auth->getUser();

    if ($user['role'] === 'guest') {
        header('Location: ../guest/dashboard.php');
    } elseif ($user['role'] === 'owner') {
        header('Location: ../owner/dashboard.php');
    } else {
        header('Location: ../login.php');
    }

    exit;
}

$user = $auth->getUser();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$users = [];
$properties = [];
$reservations = [];
$categories = [];
$stats = [
    'users' => 0,
    'properties' => 0,
    'reservations' => 0,
    'pending' => 0
];

try {
    $database = new Database();
    $connection = $database->connect();

    $userResult = $connection->query(
        "SELECT full_name, email, role, account_status
         FROM users
         WHERE role IN ('guest', 'owner')
         ORDER BY created_at DESC"
    );

    if ($userResult) {
        while ($row = $userResult->fetch_assoc()) {
            $users[] = [
                'name' => $row['full_name'],
                'email' => $row['email'],
                'role' => ucfirst($row['role']),
                'status' => ucfirst($row['account_status'])
            ];
        }
    }

    $propertyResult = $connection->query(
        "SELECT p.property_name, u.full_name AS owner_name,
                CONCAT(p.address, ', ', p.city) AS location,
                p.property_status,
                (SELECT COUNT(*)
                 FROM bookings b
                 INNER JOIN rooms r ON r.room_id = b.room_id
                 WHERE r.property_id = p.property_id) AS reservation_count,
                CASE
                    WHEN LOWER(p.description) LIKE '%luxury%' THEN 'Luxury Hotel'
                    WHEN LOWER(p.description) LIKE '%coast%' OR LOWER(p.description) LIKE '%beach%' THEN 'Beach Resort'
                    WHEN LOWER(p.description) LIKE '%mountain%' THEN 'Mountain Homestay'
                    ELSE 'Private Homestay'
                END AS category_name
         FROM properties p
         INNER JOIN users u ON u.user_id = p.owner_id
         WHERE p.property_status = 'approved'
         ORDER BY p.created_at DESC"
    );

    if ($propertyResult) {
        while ($row = $propertyResult->fetch_assoc()) {
            $properties[] = [
                'name' => $row['property_name'],
                'owner' => $row['owner_name'],
                'location' => $row['location'],
                'status' => ucfirst($row['property_status']),
                'reservations' => (int) $row['reservation_count'],
                'category' => $row['category_name']
            ];
        }
    }

    $reservationResult = $connection->query(
        "SELECT g.full_name AS guest_name, b.booking_reference,
                p.property_name, r.room_name,
                b.check_in, b.check_out, DATEDIFF(b.check_out, b.check_in) AS nights,
                b.number_of_guests,
                b.total_price, b.booking_status, b.special_requests,
                pay.payment_method, pay.payment_reference, pay.payment_status,
                CASE
                    WHEN LOWER(p.description) LIKE '%luxury%' THEN 'Luxury Hotel'
                    WHEN LOWER(p.description) LIKE '%coast%' OR LOWER(p.description) LIKE '%beach%' THEN 'Beach Resort'
                    WHEN LOWER(p.description) LIKE '%mountain%' THEN 'Mountain Homestay'
                    ELSE 'Private Homestay'
                END AS category_name
         FROM bookings b
         INNER JOIN users g ON g.user_id = b.guest_id
         INNER JOIN rooms r ON r.room_id = b.room_id
         INNER JOIN properties p ON p.property_id = r.property_id
         LEFT JOIN payments pay ON pay.booking_id = b.booking_id
         ORDER BY b.created_at DESC"
    );

    if ($reservationResult) {
        while ($row = $reservationResult->fetch_assoc()) {
            $reservations[] = [
                'guest' => $row['guest_name'],
                'reference' => $row['booking_reference'],
                'property' => $row['property_name'],
                'room' => $row['room_name'],
                'guests' => (int) $row['number_of_guests'],
                'nights' => (int) $row['nights'],
                'date' => date('F j', strtotime($row['check_in']))
                    . '–' . date('F j, Y', strtotime($row['check_out'])),
                'amount' => (float) $row['total_price'],
                'status' => ucfirst($row['booking_status']),
                'payment_method' => $row['payment_method'] ? ucwords(str_replace('_', ' ', $row['payment_method'])) : 'Not recorded',
                'payment_reference' => $row['payment_reference'] ?: '—',
                'payment_status' => $row['payment_status'] ? ucfirst($row['payment_status']) : 'Not recorded',
                'special_requests' => $row['special_requests'] ?: '—',
                'category' => $row['category_name']
            ];
        }
    }

    $categoryResult = $connection->query(
        "SELECT
            CASE
                WHEN LOWER(p.description) LIKE '%luxury%' THEN 'Luxury Hotel'
                WHEN LOWER(p.description) LIKE '%coast%' OR LOWER(p.description) LIKE '%beach%' THEN 'Beach Resort'
                WHEN LOWER(p.description) LIKE '%mountain%' THEN 'Mountain Homestay'
                ELSE 'Private Homestay'
            END AS category_name,
            COUNT(DISTINCT p.property_id) AS category_count,
            COUNT(DISTINCT b.booking_id) AS reservation_count
         FROM properties p
         LEFT JOIN rooms r ON r.property_id = p.property_id
         LEFT JOIN bookings b ON b.room_id = r.room_id
         WHERE p.property_status = 'approved'
         GROUP BY category_name
         ORDER BY category_name"
    );
    if ($categoryResult) {
        while ($row = $categoryResult->fetch_assoc()) {
            $categories[] = [
                'name' => $row['category_name'],
                'count' => (int) $row['category_count'],
                'reservations' => (int) $row['reservation_count']
            ];
        }
    }

    $statsQueries = [
        'users' => "SELECT COUNT(*) AS total FROM users WHERE role IN ('guest', 'owner')",
        'properties' => "SELECT COUNT(*) AS total FROM properties WHERE property_status = 'approved'",
        'reservations' => "SELECT COUNT(*) AS total FROM bookings",
        'pending' => "SELECT COUNT(*) AS total FROM bookings WHERE booking_status = 'pending'"
    ];

    foreach ($statsQueries as $key => $sql) {
        $result = $connection->query($sql);
        if ($result && $row = $result->fetch_assoc()) {
            $stats[$key] = (int) $row['total'];
        }
    }
} catch (RuntimeException $e) {
    error_log($e->getMessage());
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>StayScape | Administrator Dashboard</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --background: #f8f7f3;
    --white: #ffffff;
    --dark: #252820;
    --muted: #85867e;
    --gold: #b69a69;
    --border: #eae8e1;
    --cream: #eeece4;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--dark);
}

a {
    text-decoration: none;
    color: inherit;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: white;
    border-right: 1px solid var(--border);
    padding: 30px 20px;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 700;
    margin: 0 10px 45px;
    letter-spacing: -1px;
}

.logo span {
    color: var(--gold);
}

.sidebar-label {
    font-size: 10px;
    color: var(--muted);
    letter-spacing: 2px;
    font-weight: 700;
    margin: 0 12px 15px;
}

.sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-nav a {
    padding: 13px 14px;
    border-radius: 7px;
    font-size: 13px;
    color: #73746d;
    transition: .2s;
}

.sidebar-nav a:hover,
.sidebar-nav a.active {
    background: var(--cream);
    color: var(--dark);
}

.sidebar-nav a.active {
    font-weight: 700;
    border-left: 3px solid var(--gold);
}

.sidebar-nav a span {
    margin-right: 12px;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid var(--border);
    padding-top: 20px;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 10px;
}

.avatar {
    width: 39px;
    height: 39px;
    background: var(--cream);
    color: #756548;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-weight: 700;
}

.admin-profile strong {
    font-size: 12px;
    display: block;
}

.admin-profile small {
    color: var(--muted);
    font-size: 10px;
}

.logout {
    display: block;
    margin: 15px 10px 0;
    font-size: 12px;
    color: #9b6259;
}

/* MAIN CONTENT */

.main {
    margin-left: 250px;
    padding: 35px 4%;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 35px;
}

.topbar small {
    color: var(--muted);
    font-size: 11px;
}

.topbar h2 {
    font-family: 'Playfair Display', serif;
    font-size: 28px;
    font-weight: 500;
    margin-top: 5px;
}

.admin-label {
    background: var(--cream);
    color: #786849;
    padding: 10px 14px;
    border-radius: 6px;
    font-size: 11px;
}

/* WELCOME */

.welcome {
    background:
        linear-gradient(90deg, rgba(30,32,27,.83), rgba(30,32,27,.3)),
        url('https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=1600')
        center/cover;
    color: white;
    padding: 43px;
    border-radius: 12px;
    margin-bottom: 30px;
}

.welcome-label {
    color: #d8c5a0;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 12px;
}

.welcome h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    font-weight: 500;
    margin-bottom: 10px;
}

.welcome p {
    color: #e5e4df;
    font-size: 12px;
    line-height: 1.7;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 45px;
}

.stat-card {
    background: white;
    padding: 23px;
    border: 1px solid var(--border);
    border-radius: 9px;
}

.stat-icon {
    font-size: 20px;
    margin-bottom: 15px;
}

.stat-card small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.stat-card h3 {
    font-size: 27px;
    font-weight: 600;
}

.stat-note {
    color: var(--gold);
    font-size: 10px;
    margin-top: 7px;
}

/* SECTIONS */

.section {
    margin-bottom: 48px;
    scroll-margin-top: 25px;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.section-label {
    color: var(--gold);
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 8px;
}

.section-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 500;
}

/* TABLES */

.table-container {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    text-align: left;
    background: #f5f4ef;
    padding: 16px;
    color: var(--muted);
    font-size: 10px;
    letter-spacing: 1px;
    font-weight: 700;
}

td {
    padding: 17px 16px;
    border-top: 1px solid var(--border);
    font-size: 11px;
}

td strong {
    font-weight: 600;
}

/* BADGES */

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 5px;
    font-size: 10px;
}

.badge.active,
.badge.approved,
.badge.confirmed {
    background: #e8f3e9;
    color: #467c50;
}

.badge.pending {
    background: #f8f0df;
    color: #98743b;
}

.badge.cancelled {
    background: #f8e9e6;
    color: #a45c50;
}

/* REPORT CARDS */

.report-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.report-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 25px;
}

.report-card h3 {
    font-family: 'Playfair Display', serif;
    font-size: 20px;
    margin-bottom: 10px;
}

.report-card p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

/* PLACEHOLDER */

.placeholder {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 30px;
}

.placeholder p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

/* FOOTER */

footer {
    border-top: 1px solid var(--border);
    padding: 22px 0;
    color: var(--muted);
    font-size: 10px;
}

/* RESPONSIVE */

@media(max-width: 1150px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 850px) {
    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
    }
}

@media(max-width: 600px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 18px;
    }

    .logo {
        margin-bottom: 20px;
    }

    .sidebar-nav {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }

    .sidebar-bottom {
        display: none;
    }

    .main {
        margin-left: 0;
        padding: 22px 5%;
    }

    .stats-grid,
    .report-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .welcome {
        padding: 28px 22px;
    }

    .welcome h1 {
        font-size: 27px;
    }

    .topbar h2 {
        font-size: 23px;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <a href="dashboard.php" class="logo">
        Stay<span>Scape.</span>
    </a>

    <div class="sidebar-label">ADMINISTRATION</div>

    <nav class="sidebar-nav">

        <a href="#overview" class="active">
            <span>⌂</span> Overview
        </a>

        <a href="#users">
            <span>♙</span> User Management
        </a>

        <a href="#properties">
            <span>⌂</span> Properties
        </a>

        <a href="#reservations">
            <span>▤</span> Reservations
        </a>

        <a href="#categories">
            <span>▦</span> Categories
        </a>

        <a href="#reports">
            <span>▥</span> Reports
        </a>

        <a href="#settings">
            <span>⚙</span> Settings
        </a>

    </nav>

    <div class="sidebar-bottom">

        <div class="admin-profile">

            <div class="avatar">
                <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
            </div>

            <div>
                <strong><?= e($user['full_name']) ?></strong>
                <small>Administrator</small>
            </div>

        </div>

        <a href="../logout.php" class="logout">
            ↗ Sign Out
        </a>

    </div>

</aside>


<!-- MAIN CONTENT -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar" id="overview">

        <div>

            <small>ADMINISTRATION / OVERVIEW</small>

            <h2>System Overview</h2>

        </div>

        <div class="admin-label">
            ADMINISTRATOR
        </div>

    </header>


    <!-- WELCOME -->

    <section class="welcome">

        <div class="welcome-label">
            STAYSCAPE MANAGEMENT PORTAL
        </div>

        <h1>
            Welcome back,<br>
            <?= e($user['full_name']) ?>.
        </h1>

        <p>
            Monitor platform activities, manage users,
            review property listings, and oversee reservations.
        </p>

    </section>


    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon">♙</div>

            <small>Total Users</small>

            <h3><?= str_pad((string) $stats['users'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Registered accounts</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">⌂</div>

            <small>Total Properties</small>

            <h3><?= str_pad((string) $stats['properties'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Approved properties</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">▤</div>

            <small>Total Reservations</small>

            <h3><?= str_pad((string) $stats['reservations'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Confirmed reservations</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">◷</div>

            <small>Pending Approvals</small>

            <h3><?= str_pad((string) $stats['pending'], 2, '0', STR_PAD_LEFT) ?></h3>

            <div class="stat-note">Booking approvals</div>

        </div>

    </section>


    <!-- USER MANAGEMENT -->

    <section class="section" id="users">

        <div class="section-header">

            <div>

                <div class="section-label">
                    PLATFORM ACCOUNTS
                </div>

                <h2>User Management</h2>

            </div>

        </div>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>FULL NAME</th>
                        <th>EMAIL ADDRESS</th>
                        <th>ACCOUNT ROLE</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($users as $account): ?>

                        <tr>

                            <td>
                                <strong><?= e($account['name']) ?></strong>
                            </td>

                            <td><?= e($account['email']) ?></td>

                            <td><?= e($account['role']) ?></td>

                            <td>
                                <span class="badge <?= strtolower($account['status']) ?>">
                                    <?= e($account['status']) ?>
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- PROPERTY MANAGEMENT -->

    <section class="section" id="properties">

        <div class="section-header">

            <div>

                <div class="section-label">
                    PROPERTY VERIFICATION
                </div>

                <h2>Property Management</h2>

            </div>

        </div>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>PROPERTY NAME</th>
                        <th>PROPERTY OWNER</th>
                        <th>LOCATION</th>
                        <th>CATEGORY</th>
                        <th>RESERVATIONS</th>
                        <th>STATUS</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($properties as $property): ?>

                        <tr>

                            <td>
                                <strong><?= e($property['name']) ?></strong>
                            </td>

                            <td><?= e($property['owner']) ?></td>

                            <td><?= e($property['location']) ?></td>

                            <td><?= e($property['category']) ?></td>

                            <td><?= (int) $property['reservations'] ?></td>

                            <td>

                                <span class="badge <?= strtolower($property['status']) ?>">
                                    <?= e($property['status']) ?>
                                </span>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- RESERVATIONS -->

    <section class="section" id="reservations">

        <div class="section-header">

            <div>

                <div class="section-label">
                    PLATFORM BOOKING ACTIVITY
                </div>

                <h2>All Reservations</h2>

            </div>

        </div>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>GUEST</th>
                        <th>PROPERTY / ROOM</th>
                        <th>CATEGORY</th>
                        <th>DATES</th>
                        <th>GUESTS</th>
                        <th>PAYMENT</th>
                        <th>REQUESTS</th>
                        <th>AMOUNT</th>
                        <th>STATUS</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($reservations as $reservation): ?>

                        <tr>

                            <td><strong><?= e($reservation['guest']) ?></strong><br><small><?= e($reservation['reference']) ?></small></td>

                            <td><?= e($reservation['property']) ?><br><small><?= e($reservation['room']) ?></small></td>

                            <td><?= e($reservation['category']) ?></td>

                            <td><?= e($reservation['date']) ?><br><small><?= (int) $reservation['nights'] ?> <?= (int) $reservation['nights'] === 1 ? 'night' : 'nights' ?></small></td>

                            <td><?= (int) $reservation['guests'] ?></td>

                            <td><?= e($reservation['payment_method']) ?><br><small><?= e($reservation['payment_status']) ?><?= $reservation['payment_reference'] !== '—' ? ' · ' . e($reservation['payment_reference']) : '' ?></small></td>

                            <td><?= e($reservation['special_requests']) ?></td>

                            <td>₱<?= number_format($reservation['amount']) ?></td>

                            <td>

                                <span class="badge <?= strtolower($reservation['status']) ?>">
                                    <?= e($reservation['status']) ?>
                                </span>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- CATEGORIES -->

    <section class="section" id="categories">

        <div class="section-header">

            <div>

                <div class="section-label">
                    SYSTEM CLASSIFICATION
                </div>

                <h2>Accommodation Categories</h2>

            </div>

        </div>

        <?php if (count($categories) === 0): ?>
            <div class="placeholder"><p>No approved accommodation categories yet.</p></div>
        <?php else: ?>
            <div class="report-grid">
                <?php foreach ($categories as $category): ?>
                    <div class="report-card">
                        <h3><?= e($category['name']) ?></h3>
                        <p><?= (int) $category['count'] ?> approved <?= (int) $category['count'] === 1 ? 'property' : 'properties' ?> · <?= (int) $category['reservations'] ?> <?= (int) $category['reservations'] === 1 ? 'reservation' : 'reservations' ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>


    <!-- REPORTS -->

    <section class="section" id="reports">

        <div class="section-header">

            <div>

                <div class="section-label">
                    SYSTEM PERFORMANCE
                </div>

                <h2>Reports and Analytics</h2>

            </div>

        </div>

        <div class="report-grid">

            <div class="report-card">

                <h3>User Reports</h3>

                <p>
                    View guest registrations, property owner
                    registrations, and account activity.
                </p>

            </div>

            <div class="report-card">

                <h3>Booking Reports</h3>

                <p>
                    Monitor reservations, cancellations,
                    booking statuses, and accommodation activity.
                </p>

            </div>

            <div class="report-card">

                <h3>Property Reports</h3>

                <p>
                    Review property listings, approvals,
                    and accommodation categories.
                </p>

            </div>

            <div class="report-card">

                <h3>Financial Reports</h3>

                <p>
                    Monitor payment transactions and
                    platform financial summaries.
                </p>

            </div>

        </div>

    </section>


    <!-- SETTINGS -->

    <section class="section" id="settings">

        <div class="section-header">

            <div>

                <div class="section-label">
                    ADMINISTRATOR ACCOUNT
                </div>

                <h2>Account Settings</h2>

            </div>

        </div>

        <div class="placeholder">

            <p>
                Administrator Name: <?= e($user['full_name']) ?><br>
                Email Address: <?= e($user['email']) ?><br>
                Account Type: Administrator
            </p>

            <br>

            <a href="../logout.php" style="color:#b69a69;font-size:12px;">
                Sign Out →
            </a>

        </div>

    </section>


    <!-- FOOTER -->

    <footer>

        © <?= date('Y') ?> StayScape. All rights reserved.

    </footer>

</main>

</body>
</html>
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
