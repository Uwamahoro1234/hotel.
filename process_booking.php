<?php
require_once __DIR__ . "/config/database.php";

if (!isset($_SESSION["user_id"])) {
    $_SESSION["flash_error"] = "Please login first.";
    header("Location: /Izuba_hotel/login.php");
    exit;
}

if (($_SESSION["role"] ?? "") !== "guest") {
    $_SESSION["flash_error"] = "Only client accounts can make bookings.";
    header("Location: /Izuba_hotel/dashboard.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: /Izuba_hotel/rooms.php");
    exit;
}

$roomId = (int) ($_POST["room_id"] ?? 0);
$checkIn = $_POST["check_in"] ?? "";
$checkOut = $_POST["check_out"] ?? "";

if ($roomId <= 0 || $checkIn === "" || $checkOut === "") {
    $_SESSION["flash_error"] = "Please complete all booking details.";
    header("Location: /Izuba_hotel/rooms.php");
    exit;
}

$checkInDate = strtotime($checkIn);
$checkOutDate = strtotime($checkOut);
$today = strtotime(date("Y-m-d"));

if ($checkInDate < $today || $checkOutDate <= $checkInDate) {
    $_SESSION["flash_error"] = "Invalid booking dates.";
    header("Location: /Izuba_hotel/booking.php?room_id=" . $roomId);
    exit;
}

$roomStmt = $pdo->prepare("SELECT * FROM rooms WHERE id = ? AND status = 'available'");
$roomStmt->execute([$roomId]);
$room = $roomStmt->fetch();

if (!$room) {
    $_SESSION["flash_error"] = "Room is not available.";
    header("Location: /Izuba_hotel/rooms.php");
    exit;
}

$overlapStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM bookings
     WHERE room_id = ?
       AND booking_status IN ('pending', 'confirmed')
       AND (check_in < ? AND check_out > ?)"
);
$overlapStmt->execute([$roomId, $checkOut, $checkIn]);
$overlapCount = (int) $overlapStmt->fetchColumn();

if ($overlapCount > 0) {
    $_SESSION["flash_error"] = "Room is already booked for the selected dates.";
    header("Location: /Izuba_hotel/booking.php?room_id=" . $roomId);
    exit;
}

$nights = (int) (($checkOutDate - $checkInDate) / 86400);
$totalPrice = $nights * (float) $room["price_per_night"];

$pdo->beginTransaction();
try {
    $insert = $pdo->prepare(
        "INSERT INTO bookings (user_id, room_id, check_in, check_out, total_price, booking_status)
         VALUES (?, ?, ?, ?, ?, 'confirmed')"
    );
    $insert->execute([
        (int) $_SESSION["user_id"],
        $roomId,
        $checkIn,
        $checkOut,
        $totalPrice,
    ]);

    // Mark room as taken immediately after successful booking.
    $markTaken = $pdo->prepare("UPDATE rooms SET status = 'occupied' WHERE id = ?");
    $markTaken->execute([$roomId]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $_SESSION["flash_error"] = "Could not complete booking. Please try again.";
    header("Location: /Izuba_hotel/booking.php?room_id=" . $roomId);
    exit;
}

$_SESSION["flash_message"] = "Booking confirmed successfully.";
header("Location: /Izuba_hotel/my_bookings.php");
exit;
