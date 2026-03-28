<?php
require_once __DIR__ . "/config/database.php";

if (!isset($_SESSION["user_id"])) {
    $_SESSION["flash_error"] = "Please login to view your bookings.";
    header("Location: /Izuba_hotel/login.php");
    exit;
}

function refreshRoomStatus(PDO $pdo, int $roomId): void
{
    $activeCountStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM bookings
         WHERE room_id = ? AND booking_status IN ('pending', 'confirmed')"
    );
    $activeCountStmt->execute([$roomId]);
    $activeCount = (int) $activeCountStmt->fetchColumn();

    if ($activeCount > 0) {
        $setOccupied = $pdo->prepare("UPDATE rooms SET status = 'occupied' WHERE id = ?");
        $setOccupied->execute([$roomId]);
        return;
    }

    // Only auto-open occupied rooms. Leave maintenance rooms untouched.
    $setAvailable = $pdo->prepare("UPDATE rooms SET status = 'available' WHERE id = ? AND status = 'occupied'");
    $setAvailable->execute([$roomId]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancel_booking_id"])) {
    $bookingId = (int) $_POST["cancel_booking_id"];
    $roomStmt = $pdo->prepare("SELECT room_id FROM bookings WHERE id = ? AND user_id = ?");
    $roomStmt->execute([$bookingId, (int) $_SESSION["user_id"]]);
    $bookingRoom = $roomStmt->fetch();

    $cancel = $pdo->prepare(
        "UPDATE bookings SET booking_status = 'cancelled'
         WHERE id = ? AND user_id = ? AND booking_status IN ('pending', 'confirmed')"
    );
    $cancel->execute([$bookingId, (int) $_SESSION["user_id"]]);

    if ($bookingRoom) {
        refreshRoomStatus($pdo, (int) $bookingRoom["room_id"]);
    }

    $_SESSION["flash_message"] = "Booking cancelled.";
    header("Location: /Izuba_hotel/my_bookings.php");
    exit;
}

$stmt = $pdo->prepare(
    "SELECT b.*, r.room_number, r.room_type, r.price_per_night
     FROM bookings b
     JOIN rooms r ON b.room_id = r.id
     WHERE b.user_id = ?
     ORDER BY b.created_at DESC"
);
$stmt->execute([(int) $_SESSION["user_id"]]);
$bookings = $stmt->fetchAll();

require_once __DIR__ . "/includes/header.php";
?>

<section>
    <h1>My Bookings</h1>
    <?php if (empty($bookings)): ?>
        <div class="card"><p>You have no bookings yet.</p></div>
    <?php else: ?>
        <div class="table-wrap card">
            <table>
                <thead>
                <tr>
                    <th>Room</th>
                    <th>Dates</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($bookings as $booking): ?>
                    <tr>
                        <td><?= htmlspecialchars($booking["room_type"]) ?> (<?= htmlspecialchars($booking["room_number"]) ?>)</td>
                        <td><?= htmlspecialchars($booking["check_in"]) ?> to <?= htmlspecialchars($booking["check_out"]) ?></td>
                        <td>$<?= number_format((float) $booking["total_price"], 2) ?></td>
                        <td><span class="status status-<?= htmlspecialchars($booking["booking_status"]) ?>"><?= htmlspecialchars(ucfirst($booking["booking_status"])) ?></span></td>
                        <td>
                            <div class="inline-actions">
                                <a class="btn btn-outline-dark" href="/Izuba_hotel/invoice.php?booking_id=<?= (int) $booking["id"] ?>">Download PDF</a>
                                <?php if (in_array($booking["booking_status"], ["pending", "confirmed"], true)): ?>
                                    <form method="POST" onsubmit="return confirm('Cancel this booking?');">
                                        <input type="hidden" name="cancel_booking_id" value="<?= (int) $booking["id"] ?>">
                                        <button type="submit" class="btn btn-danger">Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
