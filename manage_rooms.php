<?php
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION["user_id"]) || !in_array(($_SESSION["role"] ?? ""), ["admin", "staff"], true)) {
    $_SESSION["flash_error"] = "Staff access required.";
    header("Location: /Izuba_hotel/login.php");
    exit;
}

function handleRoomImageUpload(array $file): array
{
    if (!isset($file["error"]) || $file["error"] === UPLOAD_ERR_NO_FILE) {
        return ["ok" => true, "filename" => null];
    }

    if ($file["error"] !== UPLOAD_ERR_OK) {
        return ["ok" => false, "error" => "Image upload failed."];
    }

    $maxBytes = 3 * 1024 * 1024; // 3MB
    if (!isset($file["size"]) || $file["size"] > $maxBytes) {
        return ["ok" => false, "error" => "Image must be 3MB or less."];
    }

    $tmpName = $file["tmp_name"] ?? "";
    if ($tmpName === "" || !is_uploaded_file($tmpName)) {
        return ["ok" => false, "error" => "Invalid upload."];
    }

    $imageInfo = @getimagesize($tmpName);
    if ($imageInfo === false) {
        return ["ok" => false, "error" => "Please upload a valid image file."];
    }

    $mime = $imageInfo["mime"] ?? "";
    $allowed = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp",
    ];
    if (!isset($allowed[$mime])) {
        return ["ok" => false, "error" => "Allowed image types: JPG, PNG, WEBP."];
    }

    $uploadDir = realpath(__DIR__ . "/../assets/images/rooms");
    if ($uploadDir === false) {
        return ["ok" => false, "error" => "Upload folder is missing."];
    }

    $filename = "room_" . date("Ymd_His") . "_" . bin2hex(random_bytes(6)) . "." . $allowed[$mime];
    $target = $uploadDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpName, $target)) {
        return ["ok" => false, "error" => "Could not save uploaded image."];
    }

    return ["ok" => true, "filename" => $filename];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["create_room"])) {
        $roomNumber = trim($_POST["room_number"] ?? "");
        $roomType = trim($_POST["room_type"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $price = (float) ($_POST["price_per_night"] ?? 0);
        $status = $_POST["status"] ?? "available";

        if ($roomNumber !== "" && $roomType !== "" && $price > 0) {
            $upload = handleRoomImageUpload($_FILES["image"] ?? []);
            if (!$upload["ok"]) {
                $_SESSION["flash_error"] = $upload["error"] ?? "Image upload error.";
            } else {
                $insert = $pdo->prepare(
                    "INSERT INTO rooms (room_number, room_type, description, price_per_night, status, image)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $insert->execute([$roomNumber, $roomType, $description, $price, $status, $upload["filename"]]);
                $_SESSION["flash_message"] = "Room added successfully.";
            }
        } else {
            $_SESSION["flash_error"] = "Please fill room number, type, and valid price.";
        }
    }

    if (isset($_POST["update_room_id"])) {
        $id = (int) $_POST["update_room_id"];
        $status = $_POST["status"] ?? "available";
        $imageFile = $_FILES["image"] ?? [];

        if (isset($imageFile["error"]) && $imageFile["error"] !== UPLOAD_ERR_NO_FILE) {
            $upload = handleRoomImageUpload($imageFile);
            if (!$upload["ok"]) {
                $_SESSION["flash_error"] = $upload["error"] ?? "Image upload error.";
                header("Location: /Izuba_hotel/admin/manage_rooms.php");
                exit;
            }

            $prevStmt = $pdo->prepare("SELECT image FROM rooms WHERE id = ?");
            $prevStmt->execute([$id]);
            $prev = $prevStmt->fetch();
            $prevImage = $prev["image"] ?? null;

            $update = $pdo->prepare("UPDATE rooms SET status = ?, image = ? WHERE id = ?");
            $update->execute([$status, $upload["filename"], $id]);

            if ($prevImage) {
                $prevPath = __DIR__ . "/../assets/images/rooms/" . basename((string) $prevImage);
                if (is_file($prevPath)) {
                    @unlink($prevPath);
                }
            }

            $_SESSION["flash_message"] = "Room updated (status + image).";
        } else {
            $update = $pdo->prepare("UPDATE rooms SET status = ? WHERE id = ?");
            $update->execute([$status, $id]);
            $_SESSION["flash_message"] = "Room status updated.";
        }
    }

    if (isset($_POST["activate_room_id"]) && ($_SESSION["role"] ?? "") === "admin") {
        $activateId = (int) $_POST["activate_room_id"];
        $activate = $pdo->prepare("UPDATE rooms SET status = 'available' WHERE id = ? AND status = 'occupied'");
        $activate->execute([$activateId]);
        $_SESSION["flash_message"] = "Room activated and available for new bookings.";
    }

    header("Location: /Izuba_hotel/admin/manage_rooms.php");
    exit;
}

$rooms = $pdo->query("SELECT * FROM rooms ORDER BY room_number ASC")->fetchAll();

require_once __DIR__ . "/../includes/header.php";
?>

<section>
    <h1>Manage Rooms</h1>

    <div class="card">
        <h2>Add New Room</h2>
        <form method="POST" class="form" enctype="multipart/form-data">
            <input type="hidden" name="create_room" value="1">
            <label>Room Number
                <input type="text" name="room_number" required>
            </label>
            <label>Room Type
                <input type="text" name="room_type" required>
            </label>
            <label>Description
                <textarea name="description" rows="3"></textarea>
            </label>
            <label>Price per Night
                <input type="number" name="price_per_night" min="1" step="0.01" required>
            </label>
            <label>Status
                <select name="status">
                    <option value="available">Available</option>
                    <option value="occupied">Occupied</option>
                    <option value="maintenance">Maintenance</option>
                </select>
            </label>
            <label>Room Image (optional)
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
            </label>
            <button type="submit" class="btn">Add Room</button>
        </form>
    </div>

    <div class="table-wrap card">
        <h2>All Rooms</h2>
        <table>
            <thead>
            <tr>
                <th>Image</th>
                <th>Room #</th>
                <th>Type</th>
                <th>Price</th>
                <th>Status</th>
                <th>Update Status</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rooms as $room): ?>
                <tr>
                    <td>
                        <?php if (!empty($room["image"])): ?>
                            <img class="room-thumb" src="/Izuba_hotel/assets/images/rooms/<?= htmlspecialchars($room["image"]) ?>" alt="Room image">
                        <?php else: ?>
                            <span class="muted">No image</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($room["room_number"]) ?></td>
                    <td><?= htmlspecialchars($room["room_type"]) ?></td>
                    <td>$<?= number_format((float) $room["price_per_night"], 2) ?></td>
                    <td><?= htmlspecialchars(ucfirst($room["status"])) ?></td>
                    <td>
                        <div class="inline-actions">
                            <form method="POST" class="inline-form" enctype="multipart/form-data">
                                <input type="hidden" name="update_room_id" value="<?= (int) $room["id"] ?>">
                                <select name="status">
                                    <option value="available" <?= $room["status"] === "available" ? "selected" : "" ?>>Available</option>
                                    <option value="occupied" <?= $room["status"] === "occupied" ? "selected" : "" ?>>Occupied</option>
                                    <option value="maintenance" <?= $room["status"] === "maintenance" ? "selected" : "" ?>>Maintenance</option>
                                </select>
                                <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
                                <button class="btn" type="submit">Save</button>
                            </form>
                            <?php if (($_SESSION["role"] ?? "") === "admin" && $room["status"] === "occupied"): ?>
                                <form method="POST" onsubmit="return confirm('Activate this room for new bookings?');">
                                    <input type="hidden" name="activate_room_id" value="<?= (int) $room["id"] ?>">
                                    <button class="btn btn-outline-dark" type="submit">Activate Room</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>
