<?php
require_once __DIR__ . "/config/database.php";

$isLoggedIn = isset($_SESSION["user_id"]);
$isStaffActor = $isLoggedIn && in_array(($_SESSION["role"] ?? ""), ["admin", "staff"], true);
$roomId = isset($_GET["room_id"]) ? (int) $_GET["room_id"] : 0;
$next = $_GET["next"] ?? "";

if ($isLoggedIn && !$isStaffActor) {
    header("Location: /Izuba_hotel/dashboard.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $roomId = (int) ($_POST["room_id"] ?? $roomId);
    $next = (string) ($_POST["next"] ?? $next);
    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if ($fullName === "" || $email === "" || $password === "") {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    } else {
        $checkUser = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $checkUser->execute([$email]);
        if ($checkUser->fetch()) {
            $error = "Email is already registered.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->beginTransaction();
            try {
                $insert = $pdo->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'guest')");
                $insert->execute([$fullName, $email, $hash]);
                $newUserId = (int) $pdo->lastInsertId();

                $insertClient = $pdo->prepare("INSERT INTO clients (user_id) VALUES (?)");
                $insertClient->execute([$newUserId]);

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }

            if ($isStaffActor) {
                $_SESSION["flash_message"] = "Client account created successfully.";
                header("Location: /Izuba_hotel/register.php");
                exit;
            }

            // Self-registration: auto-login as client and continue booking flow.
            $_SESSION["user_id"] = $newUserId;
            $_SESSION["full_name"] = $fullName;
            $_SESSION["email"] = $email;
            $_SESSION["role"] = "guest";
            $_SESSION["flash_message"] = "Registration successful. Continue with your booking.";

            if ($next === "booking" && $roomId > 0) {
                header("Location: /Izuba_hotel/booking.php?room_id=" . $roomId);
                exit;
            }

            header("Location: /Izuba_hotel/client/dashboard.php");
            exit;
        }
    }
}

require_once __DIR__ . "/includes/header.php";
?>

<section class="auth-card card">
    <h1><?= $isStaffActor ? "Register Client" : "Client Registration" ?></h1>
    <?php if (!$isStaffActor): ?>
        <p class="muted">Create your client account to book this room.</p>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST" class="form">
        <input type="hidden" name="next" value="<?= htmlspecialchars($next) ?>">
        <input type="hidden" name="room_id" value="<?= $roomId ?>">
        <label>Full Name
            <input type="text" name="full_name" required>
        </label>
        <label>Email
            <input type="email" name="email" required>
        </label>
        <label>Password
            <input type="password" name="password" minlength="6" required>
        </label>
        <label>Confirm Password
            <input type="password" name="confirm_password" minlength="6" required>
        </label>
        <button type="submit" class="btn">Register</button>
    </form>
</section>

<?php require_once __DIR__ . "/includes/footer.php"; ?>
