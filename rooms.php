<?php
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/header.php";

$rooms = $pdo->query("SELECT * FROM rooms ORDER BY room_number ASC")->fetchAll();
?>

<section>
    <h1>Available Rooms</h1>
    <p>Choose the room that best fits your stay.</p>

    <div class="grid rooms-grid">
        <?php foreach ($rooms as $room): ?>
            <article class="card room-card">
                <?php if (!empty($room["image"])): ?>
                    <img class="room-image" src="/Izuba_hotel/assets/images/rooms/<?= htmlspecialchars($room["image"]) ?>" alt="Room image">
                <?php endif; ?>
                <h3><?= htmlspecialchars($room["room_type"]) ?> - Room <?= htmlspecialchars($room["room_number"]) ?></h3>
                <p><?= htmlspecialchars($room["description"] ?: "No description yet.") ?></p>
                <p><strong>Status:</strong> <?= htmlspecialchars(ucfirst($room["status"])) ?></p>
                <p class="price">$<?= number_format((float) $room["price_per_night"], 2) ?> / night</p>
                <?php if ($room["status"] === "available"): ?>
                    <a href="/Izuba_hotel/booking.php?room_id=<?= (int) $room["id"] ?>" class="btn">Book This Room</a>
                <?php else: ?>
                    <button class="btn btn-muted" disabled>Not Available</button>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
