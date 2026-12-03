
<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Booking.php';

$auth = new Auth();

// Protect the guest dashboard
if (!$auth->isLoggedIn()) {
    header('Location: ../login.php');
    exit;
}

if (!$auth->hasRole('guest')) {
    $user = $auth->getUser();

    if ($user['role'] === 'owner') {
        header('Location: ../owner/dashboard.php');
    } elseif ($user['role'] === 'admin') {
        header('Location: ../admin/dashboard.php');
    } else {
        header('Location: ../login.php');
    }

    exit;
}

$user = $auth->getUser();
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$accommodations = [];

try {
    require_once __DIR__ . '/../config/Database.php';
    $database = new Database();
    $connection = $database->connect();
    $listingSql = "SELECT r.room_id, r.room_name, r.price_per_night, r.capacity,
                          r.room_image, p.property_name, p.address, p.city, p.description
                   FROM rooms r
                   INNER JOIN properties p ON p.property_id = r.property_id
                   WHERE p.property_status = 'approved'
                     AND r.room_status = 'available'
                   ORDER BY r.created_at DESC";
    $listingResult = $connection->query($listingSql);
    if ($listingResult) {
        while ($row = $listingResult->fetch_assoc()) {
            $accommodations[] = [
                'id' => (int) $row['room_id'],
                'name' => $row['property_name'],
                'location' => $row['city'] . ', Philippines',
                'type' => $row['room_name'],
                'price' => (float) $row['price_per_night'],
                'rating' => 'New',
                'image' => $row['room_image'] ?: 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=900',
                'description' => $row['description'] ?: 'Comfortable accommodation for your stay.',
                'capacity' => (int) $row['capacity']
            ];
        }
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
}

$selectedStay = null;
$requestedRoomId = (int) ($_GET['book_room'] ?? 0);
if ($requestedRoomId > 0) {
    try {
        $selectedStay = (new Booking())->getRoomByListing($requestedRoomId);
    } catch (Throwable $e) {
        error_log($e->getMessage());
    }
}

// Search approved accommodations
$destination = trim($_GET['destination'] ?? '');

$filteredAccommodations = $accommodations;

if ($destination !== '') {
    $filteredAccommodations = array_filter(
        $accommodations,
        function ($item) use ($destination) {
            return stripos($item['location'], $destination) !== false
                || stripos($item['name'], $destination) !== false
                || stripos($item['type'], $destination) !== false;
        }
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>StayScape | Guest Dashboard</title>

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

        button, input {
            font-family: inherit;
        }

        /* NAVIGATION */

        .navbar {
            height: 82px;
            background: rgba(255,255,255,0.96);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 7%;
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .logo {
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            font-weight: 700;
            letter-spacing: -1px;
        }

        .logo span {
            color: var(--gold);
        }

        .nav-links {
            display: flex;
            gap: 35px;
            align-items: center;
        }

        .nav-links a {
            font-size: 13px;
            color: #66675f;
            transition: .2s;
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: var(--gold);
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .profile {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-weight: 600;
        }

        .avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--cream);
            display: flex;
            justify-content: center;
            align-items: center;
            color: #746449;
            font-weight: 700;
        }

        .logout {
            border: 1px solid var(--border);
            padding: 10px 16px;
            border-radius: 7px;
            font-size: 12px;
            transition: .2s;
        }

        .logout:hover {
            background: var(--dark);
            color: white;
        }

        /* MAIN CONTENT */

        .container {
            width: 86%;
            max-width: 1400px;
            margin: auto;
        }

        /* HERO */

        .hero {
            min-height: 440px;
            margin-top: 35px;
            border-radius: 14px;
            overflow: hidden;
            position: relative;
            display: flex;
            align-items: center;
            background:
                linear-gradient(90deg,
                rgba(25,28,25,.78),
                rgba(25,28,25,.15)),
                url('https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=1800')
                center/cover;
        }

        .hero-content {
            color: white;
            padding: 65px;
            max-width: 690px;
        }

        .eyebrow {
            color: #d8c5a0;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 3px;
            text-transform: uppercase;
            margin-bottom: 20px;
        }

        .hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(36px, 5vw, 57px);
            line-height: 1.15;
            margin-bottom: 18px;
            font-weight: 500;
        }

        .hero p {
            color: #e3e2dc;
            font-size: 14px;
            line-height: 1.8;
            margin-bottom: 30px;
        }

        /* SEARCH */

        .search-box {
            background: white;
            padding: 12px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 12px;
            max-width: 670px;
        }

        .search-field {
            flex: 1;
            padding: 7px 12px;
            border-right: 1px solid var(--border);
        }

        .search-field label {
            display: block;
            font-size: 10px;
            color: var(--muted);
            margin-bottom: 5px;
        }

        .search-field input {
            width: 100%;
            border: none;
            outline: none;
            font-size: 13px;
            color: var(--dark);
        }

        .search-button {
            border: none;
            background: var(--dark);
            color: white;
            padding: 16px 23px;
            border-radius: 7px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
        }

        .search-button:hover {
            background: var(--gold);
        }

        /* SECTION HEADERS */

        .section {
            padding: 65px 0 15px;
        }

        .section-header {
            display: flex;
            align-items: end;
            justify-content: space-between;
            margin-bottom: 27px;
        }

        .section-label {
            color: var(--gold);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .section-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 31px;
            font-weight: 500;
        }

        .view-all {
            font-size: 12px;
            color: var(--gold);
        }

        /* ACCOMMODATION CARDS */

        .accommodation-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 22px;
        }

        .stay-card {
            background: white;
            border-radius: 11px;
            overflow: hidden;
            border: 1px solid var(--border);
            transition: .25s;
        }

        .stay-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 30px rgba(0,0,0,.07);
        }

        .stay-image {
            height: 215px;
            position: relative;
            overflow: hidden;
        }

        .stay-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: .4s;
        }

        .stay-card:hover .stay-image img {
            transform: scale(1.05);
        }

        .stay-type {
            position: absolute;
            top: 13px;
            left: 13px;
            background: white;
            padding: 7px 11px;
            border-radius: 5px;
            font-size: 10px;
            font-weight: 600;
        }

        .stay-info {
            padding: 19px;
        }

        .stay-location {
            color: var(--muted);
            font-size: 11px;
            margin-bottom: 9px;
        }

        .stay-info h3 {
            font-family: 'Playfair Display', serif;
            font-size: 19px;
            font-weight: 600;
            margin-bottom: 14px;
        }

        .stay-bottom {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid var(--border);
            padding-top: 14px;
        }

        .price {
            font-size: 17px;
            font-weight: 700;
        }

        .price small {
            font-size: 10px;
            color: var(--muted);
            font-weight: 400;
        }

        .rating {
            font-size: 12px;
            color: #a8874e;
        }

        .stay-description {
            color: var(--muted);
            font-size: 11px;
            line-height: 1.6;
            margin-bottom: 15px;
        }

        .book-button {
            display: block;
            width: 100%;
            margin-top: 14px;
            border: none;
            border-radius: 7px;
            background: var(--dark);
            color: white;
            padding: 12px;
            cursor: pointer;
            font-weight: 700;
            text-align: center;
        }

        .booking-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 500;
            background: rgba(20, 22, 18, .55);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .booking-modal.open {
            display: flex;
        }

        .booking-dialog {
            width: min(620px, 100%);
            max-height: 90vh;
            overflow-y: auto;
            background: white;
            border-radius: 12px;
            padding: 25px;
        }

        .booking-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-top: 18px;
        }

        .booking-grid label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .booking-grid input,
        .booking-grid select,
        .booking-grid textarea {
            width: 100%;
            border: 1px solid var(--border);
            border-radius: 7px;
            padding: 11px;
            font-family: inherit;
        }

        .booking-full {
            grid-column: 1 / -1;
        }

        .booking-summary {
            background: var(--cream);
            border-radius: 8px;
            padding: 14px;
        }

        /* EMPTY SEARCH */

        .empty-state {
            background: white;
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 45px 20px;
            text-align: center;
            color: var(--muted);
            grid-column: 1 / -1;
        }

        .empty-state h3 {
            color: var(--dark);
            margin-bottom: 10px;
        }

        /* DESTINATIONS */

        .destination-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
        }

        .destination-card {
            min-height: 175px;
            position: relative;
            border-radius: 10px;
            overflow: hidden;
            background-size: cover;
            background-position: center;
            display: flex;
            align-items: end;
            padding: 20px;
            color: white;
        }

        .destination-card::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(transparent, rgba(0,0,0,.65));
        }

        .destination-card h3 {
            position: relative;
            font-family: 'Playfair Display', serif;
            font-size: 21px;
        }

        /* BOOKINGS */

        .booking-placeholder {
            background: white;
            border: 1px solid var(--border);
            padding: 40px;
            border-radius: 10px;
            text-align: center;
        }

        .booking-placeholder h3 {
            font-family: 'Playfair Display', serif;
            font-size: 23px;
            margin-bottom: 10px;
        }

        .booking-placeholder p {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .booking-list {
            display: grid;
            gap: 18px;
        }

        .booking-card {
            overflow: hidden;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: 0 5px 18px rgba(37, 40, 32, .04);
        }

        .booking-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding: 22px 24px;
            border-bottom: 1px solid var(--border);
        }

        .booking-reference {
            margin-bottom: 7px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .booking-card-header h3 {
            margin-bottom: 4px;
            font-family: 'Playfair Display', serif;
            font-size: 20px;
        }

        .booking-room {
            color: var(--muted);
            font-size: 12px;
        }

        .booking-card-summary {
            display: flex;
            align-items: flex-end;
            gap: 16px;
            text-align: right;
        }

        .booking-status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            background: #f2efe7;
            color: #746449;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .booking-status.confirmed,
        .booking-status.completed {
            background: #e8f3e8;
            color: #467c50;
        }

        .booking-status.rejected,
        .booking-status.cancelled {
            background: #f8eaea;
            color: #9a4545;
        }

        .booking-total-label,
        .booking-detail-label,
        .booking-request-label {
            display: block;
            margin-bottom: 6px;
            color: var(--muted);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .7px;
            text-transform: uppercase;
        }

        .booking-total {
            color: var(--dark);
            font-size: 18px;
            font-weight: 700;
            white-space: nowrap;
        }

        .booking-detail-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            padding: 18px 24px;
        }

        .booking-detail {
            min-width: 0;
            padding: 13px;
            border-radius: 8px;
            background: #faf9f6;
        }

        .booking-detail strong {
            display: block;
            overflow-wrap: anywhere;
            font-size: 12px;
            line-height: 1.5;
        }

        .booking-detail small {
            display: block;
            margin-top: 4px;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.5;
        }

        .booking-request {
            margin: 0 24px 20px;
            padding: 14px 16px;
            border-left: 3px solid var(--gold);
            border-radius: 0 7px 7px 0;
            background: #faf9f6;
        }

        .booking-request p {
            color: var(--dark);
            font-size: 12px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        /* FOOTER */

        footer {
            background: #252820;
            color: white;
            margin-top: 80px;
            padding: 40px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        footer .logo {
            color: white;
        }

        footer p {
            font-size: 11px;
            color: #aaa99f;
        }

        /* RESPONSIVE */

        @media(max-width: 1050px) {
            .accommodation-grid,
            .destination-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .nav-links {
                gap: 15px;
            }
        }

        @media(max-width: 700px) {
            .navbar {
                height: auto;
                padding: 18px 5%;
                flex-wrap: wrap;
                gap: 15px;
            }

            .nav-links {
                order: 3;
                width: 100%;
                justify-content: space-between;
                gap: 8px;
            }

            .nav-links a {
                font-size: 11px;
            }

            .profile span {
                display: none;
            }

            .container {
                width: 92%;
            }

            .hero {
                min-height: 500px;
            }

            .hero-content {
                padding: 30px 22px;
            }

            .search-box {
                flex-direction: column;
                align-items: stretch;
            }

            .search-field {
                border-right: none;
                border-bottom: 1px solid var(--border);
            }

            .accommodation-grid,
            .destination-grid {
                grid-template-columns: 1fr;
            }

            .section-header h2 {
                font-size: 25px;
            }

            .booking-card-header {
                padding: 18px;
            }

            .booking-detail-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                padding: 14px 18px;
            }

            .booking-request {
                margin: 0 18px 18px;
            }

            footer {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }

        @media(max-width: 480px) {
            .booking-card-header {
                flex-direction: column;
            }

            .booking-card-summary {
                width: 100%;
                justify-content: space-between;
                align-items: center;
                text-align: left;
            }

            .booking-detail-grid {
                grid-template-columns: 1fr;
            }
        }

    </style>

</head>

<body>

<!-- NAVIGATION -->

<nav class="navbar">

    <a href="dashboard.php" class="logo">
        Stay<span>Scape.</span>
    </a>

    <div class="nav-links">

        <a href="#home" class="active">Home</a>
        <a href="#explore">Explore Stays</a>
        <a href="#bookings">My Bookings</a>
        <a href="#profile">My Account</a>

    </div>

    <div class="nav-right">

        <div class="profile">

            <div class="avatar">
                <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
            </div>

            <span><?= e($user['full_name']) ?></span>

        </div>

        <a href="../logout.php" class="logout">
            Logout
        </a>

    </div>

</nav>


<main class="container">

    <!-- HERO SECTION -->

    <section class="hero" id="home">

        <div class="hero-content">

            <div class="eyebrow">
                YOUR NEXT STAY STARTS HERE
            </div>

            <h1>
                Welcome back,<br>
                <?= e($user['full_name']) ?>.
            </h1>

            <p>
                Discover beautiful places, comfortable stays,
                and memorable experiences. Your next destination
                is just a few clicks away.
            </p>

            <form method="GET" action="#explore" class="search-box" id="staySearchForm">

                <div class="search-field">

                    <label>DESTINATION OR PROPERTY</label>

                    <input
                        type="text"
                        name="destination"
                        id="destinationSearch"
                        placeholder="Where would you like to stay?"
                        value="<?= e($destination) ?>"
                        autocomplete="off"
                    >

                </div>

                <button type="submit" class="search-button">
                    Search Stays
                </button>

            </form>

        </div>

    </section>


    <!-- FEATURED ACCOMMODATIONS -->

    <section class="section" id="explore">

        <div class="section-header">

            <div>

                <div class="section-label">
                    DISCOVER YOUR NEXT GETAWAY
                </div>

                <h2>
                    <?php if ($destination !== ''): ?>
                        Search Results
                    <?php else: ?>
                        Featured Stays
                    <?php endif; ?>
                </h2>

            </div>

            <a href="#explore" class="view-all">
                Explore destinations →
            </a>

        </div>


        <div class="accommodation-grid" id="accommodationGrid" aria-live="polite">

            <?php if (count($filteredAccommodations) > 0): ?>

                <?php foreach ($filteredAccommodations as $stay): ?>

                    <article class="stay-card">

                        <div class="stay-image">

                            <img
                                src="<?= e($stay['image']) ?>"
                                alt="<?= e($stay['name']) ?>"
                                loading="lazy"
                            >

                            <span class="stay-type">
                                <?= e($stay['type']) ?>
                            </span>

                        </div>

                        <div class="stay-info">

                            <div class="stay-location">
                                <?= e($stay['location']) ?>
                            </div>

                            <h3>
                                <?= e($stay['name']) ?>
                            </h3>

                            <p class="stay-description">
                                <?= e($stay['description']) ?>
                            </p>

                            <div class="stay-bottom">

                                <div class="price">
                                    ₱<?= number_format($stay['price']) ?>
                                    <small>/ night</small>
                                </div>

                                <div class="rating">
                                    ★ <?= e($stay['rating']) ?>
                                </div>

                            </div>

                                <a
                                    href="dashboard.php?book_room=<?= (int) $stay['id'] ?>#bookingModal"
                                    class="book-button"
                                    data-room-id="<?= (int) $stay['id'] ?>"
                                    data-name="<?= e($stay['name']) ?>"
                                    data-price="<?= (float) $stay['price'] ?>"
                                    data-capacity="<?= (int) $stay['capacity'] ?>"
                                >
                                    View &amp; Book
                                </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty-state">

                    <h3>No accommodations found</h3>

                    <p>
                        We couldn't find an approved listing matching
                        "<?= e($destination) ?>".
                        Try another destination.
                    </p>

                    <br>

                    <a href="dashboard.php" class="view-all">
                        Clear Search →
                    </a>

                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- POPULAR DESTINATIONS -->

    <?php if ($destination === ''): ?>

    <section class="section" id="destinations">

        <div class="section-header">

            <div>

                <div class="section-label">
                    FIND YOUR INSPIRATION
                </div>

                <h2>Popular Destinations</h2>

            </div>

        </div>

        <div class="destination-grid">

            <a
                href="dashboard.php?destination=Manila#explore"
                class="destination-card"
                style="background-image:url('https://images.unsplash.com/photo-1518509562904-e7ef99cdcc86?w=700')"
            >
                <h3>Manila</h3>
            </a>

            <a
                href="dashboard.php?destination=Tagaytay#explore"
                class="destination-card"
                style="background-image:url('https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?w=700')"
            >
                <h3>Tagaytay</h3>
            </a>

            <a
                href="dashboard.php?destination=Sorsogon#explore"
                class="destination-card"
                style="background-image:url('https://images.unsplash.com/photo-1507525428034-b723cf961d3e?w=700')"
            >
                <h3>Sorsogon</h3>
            </a>

            <a
                href="dashboard.php?destination=Baguio#explore"
                class="destination-card"
                style="background-image:url('https://images.unsplash.com/photo-1448375240586-882707db888b?w=700')"
            >
                <h3>Baguio</h3>
            </a>

        </div>

    </section>

    <?php endif; ?>


    <!-- MY BOOKINGS -->

    <section class="section" id="bookings">

        <div class="section-header">

            <div>

                <div class="section-label">
                    YOUR RESERVATIONS
                </div>

                <h2>My Bookings</h2>

            </div>

        </div>

        <?php
        $guestBookings = (new Booking())->getGuestBookings((int) $user['id']);
        ?>

        <?php if (count($guestBookings) === 0): ?>
            <div class="booking-placeholder">
                <h3>Your next adventure awaits.</h3>
                <p>Your reservation history will appear here after you make a booking.</p>
            </div>
        <?php else: ?>
            <div class="booking-list">
                <?php foreach ($guestBookings as $booking): ?>
                    <article class="booking-card">
                        <div class="booking-card-header">
                            <div>
                                <span class="booking-reference">Booking <?= e($booking['booking_reference']) ?></span>
                                <h3><?= e($booking['property_name']) ?></h3>
                                <p class="booking-room"><?= e($booking['room_name']) ?></p>
                            </div>
                            <div class="booking-card-summary">
                                <span class="booking-status <?= e(strtolower($booking['booking_status'])) ?>"><?= e(str_replace('_', ' ', $booking['booking_status'])) ?></span>
                                <div>
                                    <span class="booking-total-label">Total</span>
                                    <strong class="booking-total">₱<?= number_format((float) $booking['total_price'], 2) ?></strong>
                                </div>
                            </div>
                        </div>

                        <div class="booking-detail-grid">
                            <div class="booking-detail">
                                <span class="booking-detail-label">Stay dates</span>
                                <strong><?= e(date('M j, Y', strtotime($booking['check_in']))) ?> – <?= e(date('M j, Y', strtotime($booking['check_out']))) ?></strong>
                                <small><?= (int) $booking['nights'] ?> <?= (int) $booking['nights'] === 1 ? 'night' : 'nights' ?></small>
                            </div>
                            <div class="booking-detail">
                                <span class="booking-detail-label">Guests</span>
                                <strong><?= (int) $booking['number_of_guests'] ?> <?= (int) $booking['number_of_guests'] === 1 ? 'guest' : 'guests' ?></strong>
                            </div>
                            <div class="booking-detail">
                                <span class="booking-detail-label">Payment</span>
                                <strong><?= e($booking['payment_method'] ? ucwords(str_replace('_', ' ', $booking['payment_method'])) : 'Not recorded') ?></strong>
                                <small><?= e($booking['payment_status'] ? ucfirst($booking['payment_status']) : 'Not recorded') ?></small>
                            </div>
                            <div class="booking-detail">
                                <span class="booking-detail-label">Payment reference</span>
                                <strong><?= e($booking['payment_reference'] ?: 'Not provided') ?></strong>
                            </div>
                        </div>

                        <div class="booking-request">
                            <span class="booking-request-label">Special requests</span>
                            <p><?= e($booking['special_requests'] ?: 'No special requests') ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>


    <!-- ACCOUNT -->

    <section class="section" id="profile">

        <div class="section-header">

            <div>

                <div class="section-label">
                    ACCOUNT INFORMATION
                </div>

                <h2>My Account</h2>

            </div>

        </div>

        <div class="booking-placeholder">

            <h3><?= e($user['full_name']) ?></h3>

            <p>
                Account Type: Guest<br>
                Email Address: <?= e($user['email']) ?>
            </p>

            <br>

            <a href="../logout.php" class="view-all">
                Sign Out →
            </a>

        </div>

    </section>

</main>

<div class="booking-modal<?= $selectedStay ? ' open' : '' ?>" id="bookingModal" role="dialog" aria-modal="true" aria-labelledby="bookingTitle">
    <div class="booking-dialog">
        <div class="section-header">
            <div>
                <div class="section-label">RESERVE YOUR STAY</div>
                <h2 id="bookingTitle">Book Accommodation</h2>
            </div>
            <button type="button" id="closeBooking" class="view-all" style="border:none;background:none;cursor:pointer;">Close ×</button>
        </div>

        <form id="bookingForm" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="room_id" id="roomId" value="<?= $selectedStay ? (int) $selectedStay['room_id'] : '' ?>">

            <div class="booking-grid">
                <div class="booking-full">
                    <strong id="selectedProperty"><?= $selectedStay ? e($selectedStay['property_name']) : '' ?></strong>
                </div>
                <div>
                    <label for="checkIn">CHECK-IN</label>
                    <input type="date" id="checkIn" name="check_in" min="<?= e($today) ?>" autocomplete="off" required>
                </div>
                <div>
                    <label for="checkOut">CHECK-OUT</label>
                    <input type="date" id="checkOut" name="check_out" min="<?= e($tomorrow) ?>" autocomplete="off" required>
                </div>
                <div>
                    <label for="guestCount">NUMBER OF GUESTS</label>
                    <input type="number" id="guestCount" name="number_of_guests" min="1" max="<?= $selectedStay ? (int) $selectedStay['capacity'] : '' ?>" value="1" required>
                </div>
                <div>
                    <label for="paymentMethod">PAYMENT METHOD</label>
                    <select id="paymentMethod" name="payment_method" required>
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label for="paymentReference">PAYMENT REFERENCE (OPTIONAL)</label>
                    <input type="text" id="paymentReference" name="payment_reference" maxlength="100" placeholder="Transaction or receipt number">
                </div>
                <div>
                    <label for="proofPayment">PROOF OF PAYMENT (OPTIONAL)</label>
                    <input type="file" id="proofPayment" name="proof_of_payment" accept=".jpg,.jpeg,.png,.pdf">
                </div>
                <div class="booking-full">
                    <label for="specialRequests">SPECIAL REQUESTS / GAD ACCOMMODATIONS</label>
                    <textarea id="specialRequests" name="special_requests" rows="3" placeholder="Accessibility, pronoun preferences, solo traveler safety, or other requests"></textarea>
                </div>
                <div class="booking-full booking-summary">
                    <div>Price per night: <strong id="nightPrice">₱<?= $selectedStay ? number_format((float) $selectedStay['price_per_night'], 2) : '0' ?></strong></div>
                    <div>Nights: <strong id="nightCount">0</strong></div>
                    <div>Total: <strong id="bookingTotal">₱0</strong></div>
                </div>
                <button type="submit" class="book-button booking-full" id="submitBooking">Submit Booking</button>
            </div>
            <p id="bookingMessage" style="margin-top:12px;"></p>
        </form>
    </div>
</div>

<!-- FOOTER -->

<footer>

    <a href="dashboard.php" class="logo">
        Stay<span>Scape.</span>
    </a>

    <p>
        © <?= date('Y') ?> StayScape. All rights reserved.
    </p>

    <p>
        Find your place. Feel at home.
    </p>

</footer>

<script>
(() => {
    const modal = document.getElementById('bookingModal');
    const form = document.getElementById('bookingForm');
    const checkIn = document.getElementById('checkIn');
    const checkOut = document.getElementById('checkOut');
    const nightCount = document.getElementById('nightCount');
    const bookingTotal = document.getElementById('bookingTotal');
    let selectedPrice = <?= $selectedStay ? (float) $selectedStay['price_per_night'] : 0 ?>;

    const liveToday = <?= json_encode($today) ?>;
    const liveTomorrow = <?= json_encode($tomorrow) ?>;
    checkIn.min = liveToday;
    checkOut.min = liveTomorrow;

    document.addEventListener('click', function (event) {
        const button = event.target.closest('.book-button[data-room-id]');
        if (button) {
            event.preventDefault();
            const roomId = Number(button.dataset.roomId);
            if (roomId < 1) {
                alert('This accommodation is not available for booking yet.');
                return;
            }
            selectedPrice = Number(button.dataset.price);
            document.getElementById('roomId').value = roomId;
            document.getElementById('selectedProperty').textContent = button.dataset.name;
            document.getElementById('nightPrice').textContent = '₱' + selectedPrice.toLocaleString();
            document.getElementById('guestCount').max = button.dataset.capacity;
            document.getElementById('bookingMessage').textContent = '';
            modal.classList.add('open');
            requestAnimationFrame(calculateTotal);
            history.replaceState(null, '', '#bookingModal');
            return;
        }

        if (event.target === modal) {
            modal.classList.remove('open');
        }
    });

    document.getElementById('closeBooking').addEventListener('click', function () {
        modal.classList.remove('open');
    });

    function calculateTotal() {
        if (!checkIn.value || !checkOut.value) {
            nightCount.textContent = '0';
            bookingTotal.textContent = '₱0';
            return;
        }
        const nights = (checkOut.valueAsNumber - checkIn.valueAsNumber) / 86400000;
        if (Number.isInteger(nights) && nights > 0) {
            nightCount.textContent = nights;
            bookingTotal.textContent = '₱' + (nights * selectedPrice).toLocaleString(undefined, {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        } else {
            nightCount.textContent = '0';
            bookingTotal.textContent = '₱0';
        }
    }

    checkIn.addEventListener('change', function () {
        if (!checkIn.value) {
            checkOut.min = liveTomorrow;
            return;
        }
        const start = new Date(checkIn.value + 'T00:00:00');
        start.setDate(start.getDate() + 1);
        const nextDay = start.getFullYear() + '-'
            + String(start.getMonth() + 1).padStart(2, '0') + '-'
            + String(start.getDate()).padStart(2, '0');
        checkOut.min = nextDay;
        if (!checkOut.value || checkOut.value <= checkIn.value) {
            checkOut.value = nextDay;
        }
        calculateTotal();
    });
    [checkIn, checkOut].forEach(function (dateInput) {
        ['input', 'change', 'keyup', 'blur'].forEach(function (eventName) {
            dateInput.addEventListener(eventName, calculateTotal);
        });
    });
    window.addEventListener('pageshow', calculateTotal);
    calculateTotal();

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        const submit = document.getElementById('submitBooking');
        submit.disabled = true;
        submit.textContent = 'Submitting...';

        fetch('../ajax/book.php', {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: {'Accept': 'application/json'}
        })
        .then(function (response) { return response.json(); })
        .then(function (result) {
            document.getElementById('bookingMessage').textContent = result.message;
            if (result.success) {
                form.reset();
                setTimeout(function () {
                    window.location.href = 'dashboard.php#bookings';
                }, 900);
            }
        })
        .catch(function () {
            document.getElementById('bookingMessage').textContent = 'Unable to submit booking.';
        })
        .finally(function () {
            submit.disabled = false;
            submit.textContent = 'Submit Booking';
        });
    });
})();
</script>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
if (window.jQuery) {
    (function ($) {
        const $form = $('#staySearchForm');
        const $input = $('#destinationSearch');
        const $grid = $('#accommodationGrid');
        let searchTimer;
        let activeRequest;

        function renderSearchResults(stays, query) {
            $grid.empty();
            if (!stays.length) {
                $('<div>').addClass('empty-state')
                    .append($('<h3>').text('No accommodations found'))
                    .append($('<p>').text('No approved listings match "' + query + '". Try another destination or stay type.'))
                    .append($('<br>'))
                    .append($('<a>').attr('href', 'dashboard.php').addClass('view-all').text('Clear Search →'))
                    .appendTo($grid);
                return;
            }

            stays.forEach(function (stay) {
                const roomId = Number(stay.room_id);
                const price = Number(stay.price_per_night);
                const $card = $('<article>').addClass('stay-card');
                const $image = $('<div>').addClass('stay-image')
                    .append($('<img>').attr({
                        src: stay.room_image || 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=900',
                        alt: stay.property_name,
                        loading: 'lazy'
                    }))
                    .append($('<span>').addClass('stay-type').text(stay.room_name));
                const $info = $('<div>').addClass('stay-info')
                    .append($('<div>').addClass('stay-location').text((stay.city || '') + ', Philippines'))
                    .append($('<h3>').text(stay.property_name))
                    .append($('<p>').addClass('stay-description').text(stay.description || 'Comfortable accommodation for your stay.'));
                const $price = $('<div>').addClass('price')
                    .text('₱' + price.toLocaleString())
                    .append($('<small>').text(' / night'));
                const $bottom = $('<div>').addClass('stay-bottom')
                    .append($price)
                    .append($('<div>').addClass('rating').text('★ New'));
                const $book = $('<a>').attr({
                    href: 'dashboard.php?book_room=' + encodeURIComponent(roomId) + '#bookingModal',
                    'data-room-id': roomId,
                    'data-name': stay.property_name,
                    'data-price': price,
                    'data-capacity': Number(stay.capacity)
                }).addClass('book-button').text('View & Book');

                $info.append($bottom, $book);
                $card.append($image, $info).appendTo($grid);
            });
        }

        function searchStays() {
            const query = $input.val().trim();
            if (activeRequest) {
                activeRequest.abort();
            }
            activeRequest = $.ajax({
                url: '../ajax/search_stays.php',
                method: 'GET',
                dataType: 'json',
                data: {destination: query}
            }).done(function (result) {
                if (result.success && Array.isArray(result.stays)) {
                    renderSearchResults(result.stays, query);
                } else {
                    $grid.empty().append($('<div>').addClass('empty-state').text(result.message || 'Unable to search accommodations.'));
                }
            }).fail(function (xhr, status) {
                if (status !== 'abort') {
                    $grid.empty().append($('<div>').addClass('empty-state').text('Unable to search accommodations. Please try again.'));
                }
            });
        }

        $input.on('input', function () {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(searchStays, 250);
        });
        $form.on('submit', function (event) {
            event.preventDefault();
            window.clearTimeout(searchTimer);
            searchStays();
            window.location.hash = 'explore';
        });
    })(window.jQuery);
}
</script>

</body>
</html>
