<?php
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    $_SESSION["flash_error"] = "Admin access required.";
    header("Location: /Izuba_hotel/login.php");
    exit;
}

$error = "";
$view = $_GET["view"] ?? "users";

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

// ------------------------------------------------------------------
// Handle Create User (unchanged)
// ------------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create_user"])) {
    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = (string) ($_POST["password"] ?? "");
    $role = (string) ($_POST["role"] ?? "staff");

    if ($fullName === "" || $email === "" || $password === "") {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif (!in_array($role, ["staff"], true)) {
        $error = "Invalid role.";
    } else {
        $exists = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $exists->execute([$email]);
        if ($exists->fetch()) {
            $error = "Email is already registered.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            // Include is_active with default 1
            $insert = $pdo->prepare("INSERT INTO users (full_name, email, password, role, is_active) VALUES (?, ?, ?, ?, 1)");
            $insert->execute([$fullName, $email, $hash, $role]);
            $_SESSION["flash_message"] = "User created successfully.";
            header("Location: /Izuba_hotel/admin/manage_users.php");
            exit;
        }
    }
}

// ------------------------------------------------------------------
// Handle Update User (new)
// ------------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_user"])) {
    $userId = (int) $_POST["user_id"];
    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $role = trim($_POST["role"] ?? "");
    $password = trim($_POST["password"] ?? "");

    if ($fullName === "" || $email === "") {
        $_SESSION["flash_error"] = "Full name and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION["flash_error"] = "Enter a valid email address.";
    } elseif (!in_array($role, ["staff", "guest"], true)) {
        $_SESSION["flash_error"] = "Invalid role.";
    } else {
        // Prevent role change for the current admin? (optional)
        // We'll allow it, but admin could downgrade themselves; better to block.
        if ($userId == $_SESSION["user_id"] && $role !== "admin") {
            $_SESSION["flash_error"] = "You cannot change your own role.";
            header("Location: /Izuba_hotel/admin/manage_users.php?edit_user_id=" . $userId);
            exit;
        }

        // Check email uniqueness (excluding current user)
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $userId]);
        if ($stmt->fetch()) {
            $_SESSION["flash_error"] = "Email is already used by another user.";
            header("Location: /Izuba_hotel/admin/manage_users.php?edit_user_id=" . $userId);
            exit;
        }

        // Build update query
        $fields = [];
        $params = [];

        $fields[] = "full_name = ?";
        $params[] = $fullName;

        $fields[] = "email = ?";
        $params[] = $email;

        $fields[] = "role = ?";
        $params[] = $role;

        if (!empty($password)) {
            if (strlen($password) < 6) {
                $_SESSION["flash_error"] = "Password must be at least 6 characters.";
                header("Location: /Izuba_hotel/admin/manage_users.php?edit_user_id=" . $userId);
                exit;
            }
            $fields[] = "password = ?";
            $params[] = password_hash($password, PASSWORD_DEFAULT);
        }

        $params[] = $userId;
        $sql = "UPDATE users SET " . implode(", ", $fields) . " WHERE id = ?";
        $update = $pdo->prepare($sql);
        $update->execute($params);

        $_SESSION["flash_message"] = "User updated successfully.";
        header("Location: /Izuba_hotel/admin/manage_users.php");
        exit;
    }
}

// ------------------------------------------------------------------
// Handle Toggle Active (new)
// ------------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["toggle_active"])) {
    $userId = (int) $_POST["user_id"];

    // Prevent admin from deactivating themselves
    if ($userId == $_SESSION["user_id"]) {
        $_SESSION["flash_error"] = "You cannot deactivate your own account.";
        header("Location: /Izuba_hotel/admin/manage_users.php");
        exit;
    }

    $stmt = $pdo->prepare("SELECT is_active FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $current = $stmt->fetchColumn();
    if ($current !== false) {
        $newStatus = $current ? 0 : 1;
        $update = $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?");
        $update->execute([$newStatus, $userId]);
        $_SESSION["flash_message"] = "User " . ($newStatus ? "activated" : "deactivated") . " successfully.";
    } else {
        $_SESSION["flash_error"] = "User not found.";
    }
    header("Location: /Izuba_hotel/admin/manage_users.php");
    exit;
}

// ------------------------------------------------------------------
// Existing client update/delete (unchanged)
// ------------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_client_id"])) {
    $clientId = (int) $_POST["update_client_id"];
    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if ($fullName === "" || $email === "") {
        $_SESSION["flash_error"] = "Client name and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION["flash_error"] = "Enter a valid client email address.";
    } else {
        $existing = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id <> ?");
        $existing->execute([$email, $clientId]);
        if ($existing->fetch()) {
            $_SESSION["flash_error"] = "That email is already used by another account.";
        } else {
            $pdo->beginTransaction();
            try {
                $updateUser = $pdo->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ? AND role = 'guest'");
                $updateUser->execute([$fullName, $email, $clientId]);

                $updateClient = $pdo->prepare("UPDATE clients SET phone = ?, address = ? WHERE user_id = ?");
                $updateClient->execute([$phone !== "" ? $phone : null, $address !== "" ? $address : null, $clientId]);

                $pdo->commit();
                $_SESSION["flash_message"] = "Client updated successfully.";
            } catch (Throwable $e) {
                $pdo->rollBack();
                $_SESSION["flash_error"] = "Could not update client.";
            }
        }
    }
    header("Location: /Izuba_hotel/admin/manage_users.php?view=clients");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_client_id"])) {
    $clientId = (int) $_POST["delete_client_id"];

    $roomRowsStmt = $pdo->prepare(
        "SELECT DISTINCT room_id
         FROM bookings
         WHERE user_id = ? AND booking_status IN ('pending', 'confirmed')"
    );
    $roomRowsStmt->execute([$clientId]);
    $roomRows = $roomRowsStmt->fetchAll();

    $pdo->beginTransaction();
    try {
        $deleteUser = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'guest'");
        $deleteUser->execute([$clientId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        $_SESSION["flash_error"] = "Could not delete client.";
        header("Location: /Izuba_hotel/admin/manage_users.php?view=clients");
        exit;
    }

    foreach ($roomRows as $row) {
        refreshRoomStatus($pdo, (int) $row["room_id"]);
    }

    $_SESSION["flash_message"] = "Client deleted successfully, and room availability refreshed.";
    header("Location: /Izuba_hotel/admin/manage_users.php?view=clients");
    exit;
}

// ------------------------------------------------------------------
// Data fetching based on view
// ------------------------------------------------------------------
if ($view === "clients") {
    $editClientId = isset($_GET["edit_client_id"]) ? (int) $_GET["edit_client_id"] : 0;
    $editClient = null;
    if ($editClientId > 0) {
        $editStmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, c.phone, c.address
             FROM users u
             INNER JOIN clients c ON c.user_id = u.id
             WHERE u.id = ? AND u.role = 'guest'"
        );
        $editStmt->execute([$editClientId]);
        $editClient = $editStmt->fetch();
    }

    $users = $pdo->query(
        "SELECT u.id, u.full_name, u.email, u.role, u.created_at, c.phone, c.address
         FROM users u
         INNER JOIN clients c ON c.user_id = u.id
         ORDER BY u.created_at DESC"
    )->fetchAll();
    $viewTitle = "Clients";
} else {
    // For user view, include is_active column
    $users = $pdo->query(
        "SELECT id, full_name, email, role, created_at, is_active
         FROM users
         WHERE role IN ('staff', 'guest')
         ORDER BY created_at DESC"
    )->fetchAll();
    $viewTitle = "Users (Staff + Guests)";

    // Determine if editing a user
    $editUserId = isset($_GET["edit_user_id"]) ? (int) $_GET["edit_user_id"] : 0;
    $editUser = null;
    if ($editUserId > 0) {
        $editStmt = $pdo->prepare("SELECT id, full_name, email, role FROM users WHERE id = ? AND role IN ('staff', 'guest')");
        $editStmt->execute([$editUserId]);
        $editUser = $editStmt->fetch();
    }
}

require_once __DIR__ . "/../includes/header.php";
?>

<section>
    <h1>Manage Users</h1>
    <p class="muted">Admin creates staff users. Staff can register clients and manage rooms/bookings.</p>

    <!-- Flash messages -->
    <?php if (isset($_SESSION["flash_message"])): ?>
        <div class="alert success"><?= htmlspecialchars($_SESSION["flash_message"]) ?></div>
        <?php unset($_SESSION["flash_message"]); ?>
    <?php endif; ?>
    <?php if (isset($_SESSION["flash_error"])): ?>
        <div class="alert danger"><?= htmlspecialchars($_SESSION["flash_error"]) ?></div>
        <?php unset($_SESSION["flash_error"]); ?>
    <?php endif; ?>

    <?php if ($view !== "clients"): ?>
        <!-- Add User Form (unchanged) -->
        <div class="card">
            <h2>Add User</h2>
            <?php if ($error !== ""): ?>
                <div class="alert danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="POST" class="form">
                <input type="hidden" name="create_user" value="1">
                <label>Full Name
                    <input type="text" name="full_name" required>
                </label>
                <label>Email
                    <input type="email" name="email" required>
                </label>
                <label>Temporary Password
                    <input type="password" name="password" minlength="6" required>
                </label>
                <label>Role
                    <select name="role">
                        <option value="staff" selected>Staff (can manage rooms & bookings)</option>
                    </select>
                </label>
                <button class="btn" type="submit">Create User</button>
            </form>
        </div>

        <!-- Edit User Form (new) -->
        <?php if ($editUser): ?>
            <div class="card">
                <h2>Edit User</h2>
                <form method="POST" class="form">
                    <input type="hidden" name="update_user" value="1">
                    <input type="hidden" name="user_id" value="<?= $editUser['id'] ?>">
                    <label>Full Name
                        <input type="text" name="full_name" value="<?= htmlspecialchars($editUser['full_name']) ?>" required>
                    </label>
                    <label>Email
                        <input type="email" name="email" value="<?= htmlspecialchars($editUser['email']) ?>" required>
                    </label>
                    <label>Role
                        <select name="role">
                            <option value="staff" <?= $editUser['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                            <option value="guest" <?= $editUser['role'] === 'guest' ? 'selected' : '' ?>>Guest</option>
                        </select>
                    </label>
                    <label>New Password (leave blank to keep current)
                        <input type="password" name="password" minlength="6">
                    </label>
                    <div class="inline-actions">
                        <button class="btn" type="submit">Update User</button>
                        <a class="btn btn-outline-dark" href="/Izuba_hotel/admin/manage_users.php">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="table-wrap card">
        <?php if ($view === "clients"): ?>
            <!-- Client edit form (unchanged) -->
            <h2>Edit Client</h2>
            <?php if ($editClient): ?>
                <form method="POST" class="form">
                    <input type="hidden" name="update_client_id" value="<?= (int) $editClient["id"] ?>">
                    <label>Full Name
                        <input type="text" name="full_name" value="<?= htmlspecialchars((string) $editClient["full_name"]) ?>" required>
                    </label>
                    <label>Email
                        <input type="email" name="email" value="<?= htmlspecialchars((string) $editClient["email"]) ?>" required>
                    </label>
                    <label>Phone
                        <input type="text" name="phone" value="<?= htmlspecialchars((string) ($editClient["phone"] ?? "")) ?>">
                    </label>
                    <label>Address
                        <input type="text" name="address" value="<?= htmlspecialchars((string) ($editClient["address"] ?? "")) ?>">
                    </label>
                    <div class="inline-actions">
                        <button class="btn" type="submit">Update Client</button>
                        <a class="btn btn-outline-dark" href="/Izuba_hotel/admin/manage_users.php?view=clients">Cancel</a>
                    </div>
                </form>
            <?php else: ?>
                <p class="muted">Choose a client from the list below to edit details.</p>
            <?php endif; ?>
            <hr>
        <?php endif; ?>

        <h2><?= htmlspecialchars($viewTitle) ?>: <?= count($users) ?></h2>
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <?php if ($view === "clients"): ?>
                    <th>Phone</th>
                    <th>Address</th>
                <?php endif; ?>
                <th>Role</th>
                <?php if ($view !== "clients"): ?>
                    <th>Status</th>
                <?php endif; ?>
                <th>Created</th>
                <?php if ($view === "clients"): ?>
                    <th>Actions</th>
                <?php else: ?>
                    <th>Actions</th>
                <?php endif; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
            <tr>
                <?php if ($view === "clients"): ?>
                    <td><?= htmlspecialchars($u["full_name"]) ?></td>
                    <td><?= htmlspecialchars($u["email"]) ?></td>
                    <td><?= htmlspecialchars((string) ($u["phone"] ?? "-")) ?></td>
                    <td><?= htmlspecialchars((string) ($u["address"] ?? "-")) ?></td>
                    <td><?= htmlspecialchars($u["role"]) ?></td>
                    <td><?= htmlspecialchars($u["created_at"]) ?></td>
                    <td>
                        <div class="inline-actions">
                            <a class="btn" href="/Izuba_hotel/admin/manage_users.php?view=clients&edit_client_id=<?= (int) $u["id"] ?>">Edit</a>
                            <form method="POST" onsubmit="return confirm('Delete this client? Related bookings will be removed.');">
                                <input type="hidden" name="delete_client_id" value="<?= (int) $u["id"] ?>">
                                <button class="btn btn-danger" type="submit">Delete</button>
                            </form>
                        </div>
                    </td>
                <?php else: ?>
                    <td><?= htmlspecialchars($u["full_name"]) ?></td>
                    <td><?= htmlspecialchars($u["email"]) ?></td>
                    <td><?= htmlspecialchars($u["role"]) ?></td>
                    <td>
                        <span class="badge <?= $u["is_active"] ? 'badge-success' : 'badge-danger' ?>">
                            <?= $u["is_active"] ? 'Active' : 'Inactive' ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($u["created_at"]) ?></td>
                    <td>
                        <div class="inline-actions">
                            <a class="btn" href="/Izuba_hotel/admin/manage_users.php?edit_user_id=<?= (int) $u["id"] ?>">Edit</a>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <button type="submit" name="toggle_active" class="btn btn-sm <?= $u['is_active'] ? 'btn-warning' : 'btn-success' ?>">
                                    <?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>
                                </button>
                            </form>
                        </div>
                    </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . "/../includes/footer.php"; ?>