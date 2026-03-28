<?php
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION["user_id"]) || !in_array(($_SESSION["role"] ?? ""), ["admin", "staff"], true)) {
    $_SESSION["flash_error"] = "Staff access required.";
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

    $setAvailable = $pdo->prepare("UPDATE rooms SET status = 'available' WHERE id = ? AND status = 'occupied'");
    $setAvailable->execute([$roomId]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["booking_id"], $_POST["booking_status"])) {
    $bookingId = (int) $_POST["booking_id"];
    $status = $_POST["booking_status"];
    if (in_array($status, ["pending", "confirmed", "cancelled"], true)) {
        $roomStmt = $pdo->prepare("SELECT room_id FROM bookings WHERE id = ?");
        $roomStmt->execute([$bookingId]);
        $bookingRoom = $roomStmt->fetch();

        $stmt = $pdo->prepare("UPDATE bookings SET booking_status = ? WHERE id = ?");
        $stmt->execute([$status, $bookingId]);

        if ($bookingRoom) {
            refreshRoomStatus($pdo, (int) $bookingRoom["room_id"]);
        }

        $_SESSION["flash_message"] = "Booking status updated.";
    }
    header("Location: /Izuba_hotel/admin/manage_bookings.php");
    exit;
}

$statusFilter = $_GET["status"] ?? "";
$allowedStatus = ["pending", "confirmed", "cancelled"];

if (in_array($statusFilter, $allowedStatus, true)) {
    $stmtBookings = $pdo->prepare(
        "SELECT b.*, u.full_name, u.email, r.room_number, r.room_type
         FROM bookings b
         JOIN users u ON b.user_id = u.id
         JOIN rooms r ON b.room_id = r.id
         WHERE b.booking_status = ?
         ORDER BY b.created_at DESC"
    );
    $stmtBookings->execute([$statusFilter]);
    $bookings = $stmtBookings->fetchAll();

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE booking_status = ?");
    $countStmt->execute([$statusFilter]);
    $filteredCount = (int) $countStmt->fetchColumn();

    $revenueStmt = $pdo->prepare("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE booking_status = ?");
    $revenueStmt->execute([$statusFilter]);
    $filteredRevenue = (float) $revenueStmt->fetchColumn();
} else {
    $bookings = $pdo->query(
        "SELECT b.*, u.full_name, u.email, r.room_number, r.room_type
         FROM bookings b
         JOIN users u ON b.user_id = u.id
         JOIN rooms r ON b.room_id = r.id
         ORDER BY b.created_at DESC"
    )->fetchAll();
    $filteredCount = count($bookings);
    $filteredRevenue = (float) $pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM bookings")->fetchColumn();
}

require_once __DIR__ . "/../includes/header.php";
?>

<section>
    <h1>Manage Bookings</h1>
    <p class="muted">
        Showing <?= $filteredCount ?> booking(s)
        <?php if ($statusFilter !== ""): ?>
            (status: <?= htmlspecialchars($statusFilter) ?>)
        <?php endif; ?>,
        total value: $<?= number_format($filteredRevenue, 2) ?>
    </p>
    <div class="table-wrap card">
        <table>
            <thead>
            <tr>
                <th>Guest</th>
                <th>Room</th>
                <th>Dates</th>
                <th>Total</th>
                <th>Status</th>
                <th>Change</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($bookings as $booking): ?>
                <tr>
                    <td><?= htmlspecialchars($booking["full_name"]) ?><br><small><?= htmlspecialchars($booking["email"]) ?></small></td>
                    <td><?= htmlspecialchars($booking["room_type"]) ?> (<?= htmlspecialchars($booking["room_number"]) ?>)</td>
                    <td><?= htmlspecialchars($booking["check_in"]) ?> to <?= htmlspecialchars($booking["check_out"]) ?></td>
                    <td>$<?= number_format((float) $booking["total_price"], 2) ?></td>
                    <td><?= htmlspecialchars(ucfirst($booking["booking_status"])) ?></td>
                    <td>
                        <form method="POST" class="inline-form">
                            <input type="hidden" name="booking_id" value="<?= (int) $booking["id"] ?>">
                            <select name="booking_status">
                                <option value="pending" <?= $booking["booking_status"] === "pending" ? "selected" : "" ?>>Pending</option>
                                <option value="confirmed" <?= $booking["booking_status"] === "confirmed" ? "selected" : "" ?>>Confirmed</option>
                                <option value="cancelled" <?= $booking["booking_status"] === "cancelled" ? "selected" : "" ?>>Cancelled</option>
                            </select>
                            <button type="submit" class="btn">Save</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
