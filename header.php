<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = isset($_SESSION["user_id"]);
$isAdmin = $isLoggedIn && ($_SESSION["role"] ?? "") === "admin";
$isStaff = $isLoggedIn && in_array(($_SESSION["role"] ?? ""), ["staff", "admin"], true);
$currentPage = basename($_SERVER["PHP_SELF"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Izuba Hotel Reservation</title>
    <link rel="stylesheet" href="/Izuba_hotel/assets/css/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a href="/Izuba_hotel/index.php" class="brand">Izuba Hotel</a>
            <button class="menu-toggle" id="menuToggle" aria-label="Toggle menu">Menu</button>
            <nav class="main-nav" id="mainNav">
                <a class="<?= $currentPage === 'index.php' ? 'active' : '' ?>" href="/Izuba_hotel/index.php">Home</a>
                <a class="<?= $currentPage === 'rooms.php' ? 'active' : '' ?>" href="/Izuba_hotel/rooms.php">Rooms</a>
                <?php if ($isLoggedIn): ?>
                    <a class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="/Izuba_hotel/dashboard.php">Dashboard</a>
                    <a class="<?= $currentPage === 'my_bookings.php' ? 'active' : '' ?>" href="/Izuba_hotel/my_bookings.php">My Bookings</a>
                    <?php if ($isStaff): ?>
                        <a class="<?= in_array($currentPage, ['dashboard.php', 'manage_rooms.php', 'manage_bookings.php', 'manage_users.php'], true) ? 'active' : '' ?>" href="/Izuba_hotel/admin/manage_rooms.php">Manage</a>
                        <a class="<?= $currentPage === 'register.php' ? 'active' : '' ?>" href="/Izuba_hotel/register.php">Register Client</a>
                    <?php endif; ?>
                    <a href="/Izuba_hotel/logout.php">Logout</a>
                <?php else: ?>
                    <a class="<?= $currentPage === 'login.php' ? 'active' : '' ?>" href="/Izuba_hotel/login.php">Login</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main class="container">
        <?php if (!empty($_SESSION["flash_message"])): ?>
            <div class="alert success"><?= htmlspecialchars($_SESSION["flash_message"]) ?></div>
            <?php unset($_SESSION["flash_message"]); ?>
        <?php endif; ?>
        <?php if (!empty($_SESSION["flash_error"])): ?>
            <div class="alert danger"><?= htmlspecialchars($_SESSION["flash_error"]) ?></div>
            <?php unset($_SESSION["flash_error"]); ?>
        <?php endif; ?>
