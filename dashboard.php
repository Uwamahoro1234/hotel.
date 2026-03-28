<?php
require_once __DIR__ . "/config/database.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: /Izuba_hotel/login.php");
    exit;
}

$role = $_SESSION["role"] ?? "guest";

if ($role === "admin") {
    header("Location: /Izuba_hotel/admin/dashboard.php");
    exit;
}

if ($role === "staff") {
    header("Location: /Izuba_hotel/staff/dashboard.php");
    exit;
}

header("Location: /Izuba_hotel/client/dashboard.php");
exit;

