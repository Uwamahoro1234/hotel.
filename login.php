<?php
require_once __DIR__ . "/config/database.php";

if (isset($_SESSION["user_id"])) {
    header("Location: /Izuba_hotel/dashboard.php");
    exit;
}

$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $loginAs = (string) ($_POST["login_as"] ?? "client");
    $next = (string) ($_POST["next"] ?? "");
    $roomId = (int) ($_POST["room_id"] ?? 0);

    $roleMap = [
        "admin" => "admin",
        "user" => "staff",
        "client" => "guest",
    ];

    if ($email === "" || $password === "") {
        $error = "Email and password are required.";
    } elseif (!isset($roleMap[$loginAs])) {
        $error = "Please choose login type.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user["password"])) {
            $error = "Invalid login credentials.";
        } elseif ($user["role"] !== $roleMap[$loginAs]) {
            $error = "Selected login type does not match this account.";
        } elseif ($user["is_active"] != 1) {
            // Check if user account is active
            $error = "Your account is deactivated. Please contact the administrator.";
        } else {
            $_SESSION["user_id"] = (int) $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["role"] = $user["role"];
            $_SESSION["flash_message"] = "Welcome back, {$user["full_name"]}!";

            if ($loginAs === "client" && $next === "booking" && $roomId > 0) {
                header("Location: /Izuba_hotel/booking.php?room_id=" . $roomId);
                exit;
            }

            header("Location: /Izuba_hotel/dashboard.php");
            exit;
        }
    }
}

require_once __DIR__ . "/includes/header.php";
$next = $_GET["next"] ?? "";
$roomId = isset($_GET["room_id"]) ? (int) $_GET["room_id"] : 0;
?>

<section class="auth-card card">
    <h1>Login</h1>
    <p class="muted">Login as Admin, User (staff), or Client.</p>
    <?php if ($error !== ""): ?>
        <div class="alert danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST" class="form">
        <input type="hidden" name="next" value="<?= htmlspecialchars((string) $next) ?>">
        <input type="hidden" name="room_id" value="<?= $roomId ?>">
        <label>Login As
            <select name="login_as" required>
                <option value="admin">Admin</option>
                <option value="user">User</option>
                <option value="client" selected>Client</option>
            </select>
        </label>
        <label>Email
            <input type="email" name="email" required>
        </label>
        <label>Password
            <input type="password" name="password" required>
        </label>
        <button type="submit" class="btn">Login</button>
    </form>
</section>

<?php require_once __DIR__ . "/includes/footer.php"; ?>