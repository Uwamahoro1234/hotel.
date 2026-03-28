<?php
require_once __DIR__ . "/config/database.php";

$roomId = isset($_GET["room_id"]) ? (int) $_GET["room_id"] : 0;

if (!isset($_SESSION["user_id"])) {
    $_SESSION["flash_error"] = "Please register as client before booking.";
    header("Location: /Izuba_hotel/register.php?next=booking&room_id=" . $roomId);
    exit;
}

if (($_SESSION["role"] ?? "") !== "guest") {
    $_SESSION["flash_error"] = "Only client accounts can make room bookings.";
    header("Location: /Izuba_hotel/dashboard.php");
    exit;
}

$room = null;

if ($roomId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM rooms WHERE id = ? AND status = 'available'");
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();
}

if (!$room) {
    $_SESSION["flash_error"] = "Selected room is unavailable.";
    header("Location: /Izuba_hotel/rooms.php");
    exit;
}

require_once __DIR__ . "/includes/header.php";
?>

<section class="card booking-card">
    <h1>Book Room <?= htmlspecialchars($room["room_number"]) ?> - <?= htmlspecialchars($room["room_type"]) ?></h1>
    <?php if (!empty($room["image"])): ?>
        <img class="room-image" src="/Izuba_hotel/assets/images/rooms/<?= htmlspecialchars($room["image"]) ?>" alt="Room image">
    <?php endif; ?>
    <p><?= htmlspecialchars($room["description"] ?? "") ?></p>
    <p class="price">$<?= number_format((float) $room["price_per_night"], 2) ?> / night</p>

    <form method="POST" action="/Izuba_hotel/process_booking.php" class="form">
        <input type="hidden" name="room_id" value="<?= (int) $room["id"] ?>">
        <label>Check-In Date
            <input type="date" name="check_in" min="<?= date("Y-m-d") ?>" required>
        </label>
        <label>Check-Out Date
            <input type="date" name="check_out" min="<?= date("Y-m-d", strtotime("+1 day")) ?>" required>
        </label>
        <button type="submit" class="btn">Confirm Booking</button>
    </form>
</section>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
