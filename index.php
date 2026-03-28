<?php
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/header.php";

$rooms = $pdo->query("SELECT * FROM rooms WHERE status = 'available' ORDER BY price_per_night ASC LIMIT 3")->fetchAll();
?>

<section class="hero">
    <h1>Welcome to Izuba Hotel</h1>
    <p>Comfort, elegance, and a seamless reservation experience.</p>
    <div class="hero-actions">
        <a href="/Izuba_hotel/rooms.php" class="btn">Browse Rooms</a>
        <?php if (!isset($_SESSION["user_id"])): ?>
            <a href="/Izuba_hotel/register.php" class="btn btn-outline">Create Account</a>
        <?php endif; ?>
    </div>
</section>

<section>
    <h2>Featured Rooms</h2>
    <div class="grid rooms-grid">
        <?php foreach ($rooms as $room): ?>
            <article class="card room-card">
                <?php if (!empty($room["image"])): ?>
                    <img class="room-image" src="/Izuba_hotel/assets/images/rooms/<?= htmlspecialchars($room["image"]) ?>" alt="Room image">
                <?php endif; ?>
                <h3><?= htmlspecialchars($room["room_type"]) ?> - Room <?= htmlspecialchars($room["room_number"]) ?></h3>
                <p><?= htmlspecialchars($room["description"] ?: "Premium comfort for your stay.") ?></p>
                <p class="price">$<?= number_format((float) $room["price_per_night"], 2) ?> / night</p>
                <a href="/Izuba_hotel/booking.php?room_id=<?= (int) $room["id"] ?>" class="btn">Book Now</a>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
